<?php

namespace App\Support\ApiDocs;

use Illuminate\Foundation\Http\FormRequest;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Reads validation rules from source code, without running it: the rules() of a FormRequest type-hinted
 * on the action, `$request->validate([...])`, `Validator::make(..., [...])` and the same calls inside
 * private helpers of the controller that the action calls (two levels deep).
 *
 * Rules are returned as written: string rules split on "|", other expressions (Rule::in(...), closures)
 * printed as PHP. Rules built at runtime from variables are listed as "(dinamis)".
 */
class RuleExtractor
{
    private Parser $parser;

    private Standard $printer;

    private NodeFinder $finder;

    /** @var array<string, array<int, Node>> */
    private array $files = [];

    public function __construct()
    {
        $this->parser = (new ParserFactory)->createForHostVersion();
        $this->printer = new Standard;
        $this->finder = new NodeFinder;
    }

    /**
     * @return array{rules: array<string, list<string>>, form_request: ?string, summary: ?string, response: string}
     */
    public function forAction(string $class, string $method): array
    {
        $result = ['rules' => [], 'form_request' => null, 'summary' => null, 'response' => 'unknown'];

        if (! class_exists($class) || ! method_exists($class, $method)) {
            return $result;
        }

        $reflection = new ReflectionMethod($class, $method);
        $result['summary'] = $this->summary($reflection->getDocComment() ?: '');

        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
                $rules = $this->formRequestRules($type->getName());
                // Several FormRequests (e.g. a step-up password check): name the first one that has rules.
                if ($result['form_request'] === null || ($rules !== [] && $result['rules'] === [])) {
                    $result['form_request'] = $type->getName();
                }
                $result['rules'] = $this->merge($result['rules'], $rules);
            }
        }

        $node = $this->methodNode($reflection->getDeclaringClass()->getName(), $method);
        if ($node) {
            $result['rules'] = $this->merge($result['rules'], $this->inlineRules($reflection->getDeclaringClass()->getName(), $node, 2));
            $result['response'] = $this->responseKind($node);
        }

        return $result;
    }

    /** @return array<string, list<string>> */
    public function formRequestRules(string $class): array
    {
        $current = new ReflectionClass($class);
        while ($current && $current->getName() !== FormRequest::class) {
            if ($current->hasMethod('rules') && $current->getMethod('rules')->getDeclaringClass()->getName() === $current->getName()) {
                $node = $this->methodNode($current->getName(), 'rules');

                return $node ? $this->rulesFromMethod($current->getName(), $node, 2) : [];
            }
            $current = $current->getParentClass() ?: null;
        }

        return [];
    }

    /** The first sentence of a docblock, without tags. */
    private function summary(string $doc): ?string
    {
        $lines = [];
        foreach (preg_split('/\R/', $doc) as $line) {
            $line = trim(preg_replace('#^\s*(/\*\*|\*/|\*)|\*/\s*$#', '', $line));
            if ($line === '' && $lines) {
                break;
            }
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            $lines[] = $line;
        }

        return $lines ? implode(' ', $lines) : null;
    }

    /** Array returned by (or assigned and returned in) a rules() method. */
    private function rulesFromMethod(string $class, Stmt\ClassMethod $method, int $depth): array
    {
        $rules = [];
        foreach ($this->finder->findInstanceOf($method->stmts ?? [], Stmt\Return_::class) as $return) {
            $rules = $this->merge($rules, $this->arrayRules($method, $return->expr, $class, $depth));
        }

        return $rules;
    }

    /** Validation calls inside a method body, following $this->helper() calls. */
    private function inlineRules(string $class, Stmt\ClassMethod $method, int $depth): array
    {
        $rules = [];
        foreach ($this->finder->find($method->stmts ?? [], fn (Node $n) => $n instanceof Expr\MethodCall || $n instanceof Expr\StaticCall) as $call) {
            $name = $call->name instanceof Node\Identifier ? $call->name->toString() : null;
            if ($name === null) {
                continue;
            }

            if ($call instanceof Expr\MethodCall && in_array($name, ['validate', 'validateWithBag'], true)) {
                $isThis = $call->var instanceof Expr\Variable && $call->var->name === 'this';
                $index = $name === 'validateWithBag' ? 1 : ($isThis ? 1 : 0);
                if (isset($call->args[$index]) && $call->args[$index] instanceof Node\Arg) {
                    $rules = $this->merge($rules, $this->arrayRules($method, $call->args[$index]->value, $class, $depth));
                }
            } elseif ($call instanceof Expr\StaticCall && $name === 'make' && $call->class instanceof Node\Name
                && in_array(ltrim($call->class->toString(), '\\'), ['Illuminate\Support\Facades\Validator', 'Validator'], true)) {
                if (isset($call->args[1]) && $call->args[1] instanceof Node\Arg) {
                    $rules = $this->merge($rules, $this->arrayRules($method, $call->args[1]->value, $class, $depth));
                }
            } elseif ($depth > 0 && $call instanceof Expr\MethodCall && $call->var instanceof Expr\Variable && $call->var->name === 'this'
                && method_exists($class, $name)) {
                $declaring = (new ReflectionMethod($class, $name))->getDeclaringClass()->getName();
                $helper = $this->methodNode($declaring, $name);
                if ($helper && $helper !== $method) {
                    $rules = $this->merge($rules, $name === 'rules' ? $this->rulesFromMethod($declaring, $helper, $depth - 1) : $this->inlineRules($declaring, $helper, $depth - 1));
                }
            }
        }

        return $rules;
    }

    /** Rules from an expression: an array literal, a variable assigned an array, array_merge(...) or $this->rules(). */
    private function arrayRules(Stmt\ClassMethod $scope, ?Expr $expr, string $class, int $depth): array
    {
        if ($expr instanceof Expr\Array_) {
            $rules = [];
            foreach ($expr->items as $item) {
                if (! $item instanceof Node\ArrayItem) {
                    continue;
                }
                if ($item->unpack) {
                    $rules = $this->merge($rules, $this->arrayRules($scope, $item->value, $class, $depth));

                    continue;
                }
                if ($item->key === null) {
                    continue;
                }
                $key = $item->key instanceof Node\Scalar\String_ ? $item->key->value : $this->printer->prettyPrintExpr($item->key);
                $rules[$key] = $this->ruleList($item->value);
            }

            return $rules;
        }

        if ($expr instanceof Expr\Variable && is_string($expr->name)) {
            $rules = [];
            foreach ($this->finder->findInstanceOf($scope->stmts ?? [], Expr\Assign::class) as $assign) {
                if ($assign->var instanceof Expr\Variable && $assign->var->name === $expr->name) {
                    $rules = $this->merge($rules, $this->arrayRules($scope, $assign->expr, $class, $depth));
                }
                if ($assign->var instanceof Expr\ArrayDimFetch && $assign->var->var instanceof Expr\Variable
                    && $assign->var->var->name === $expr->name && $assign->var->dim instanceof Node\Scalar\String_) {
                    $rules[$assign->var->dim->value] = $this->ruleList($assign->expr);
                }
            }

            return $rules;
        }

        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Node\Name && $expr->name->toString() === 'array_merge') {
            $rules = [];
            foreach ($expr->args as $arg) {
                if ($arg instanceof Node\Arg) {
                    $rules = $this->merge($rules, $this->arrayRules($scope, $arg->value, $class, $depth));
                }
            }

            return $rules;
        }

        if ($depth > 0 && $expr instanceof Expr\MethodCall && $expr->var instanceof Expr\Variable && $expr->var->name === 'this'
            && $expr->name instanceof Node\Identifier && method_exists($class, $expr->name->toString())) {
            $declaring = (new ReflectionMethod($class, $expr->name->toString()))->getDeclaringClass()->getName();
            $helper = $this->methodNode($declaring, $expr->name->toString());

            return $helper ? $this->rulesFromMethod($declaring, $helper, $depth - 1) : [];
        }

        return [];
    }

    /** @return list<string> */
    private function ruleList(Expr $value): array
    {
        // Rule::in([...constants]) and Rule::enum(Enum::class): show the real allowed values.
        if ($value instanceof Expr\StaticCall && $value->class instanceof Node\Name && $value->name instanceof Node\Identifier
            && str_ends_with($value->class->toString(), 'Rule') && isset($value->args[0]) && $value->args[0] instanceof Node\Arg) {
            $method = $value->name->toString();
            [$ok, $evaluated] = $this->evaluate($value->args[0]->value);
            if ($ok && in_array($method, ['in', 'notIn'], true) && is_array($evaluated)) {
                return [($method === 'in' ? 'in:' : 'not_in:').implode(',', array_map('strval', array_values($evaluated)))];
            }
            if ($ok && $method === 'enum' && is_string($evaluated) && enum_exists($evaluated)) {
                return ['in:'.implode(',', array_map(fn ($case) => $case->value ?? $case->name, $evaluated::cases()))];
            }
        }

        [$ok, $evaluated] = $value instanceof Node\Scalar\String_ ? [false, null] : $this->evaluate($value);
        if ($ok && is_string($evaluated)) {
            $value = new Node\Scalar\String_($evaluated);
        }

        if ($value instanceof Node\Scalar\String_) {
            return array_values(array_filter(array_map('trim', explode('|', $value->value)), 'strlen'));
        }

        if ($value instanceof Expr\Array_) {
            $list = [];
            foreach ($value->items as $item) {
                if ($item instanceof Node\ArrayItem) {
                    $list = array_merge($list, $this->ruleList($item->value));
                }
            }

            return $list;
        }

        if ($value instanceof Expr\Closure || $value instanceof Expr\ArrowFunction) {
            return ['(closure)'];
        }

        if ($value instanceof Expr\Variable) {
            return ['(dinamis)'];
        }

        return [$this->compact($this->printer->prettyPrintExpr($value))];
    }

    /**
     * Value of a constant expression (literals, class constants, ::class, concatenation, implode,
     * array_keys/array_values). Anything else, such as a method call, is not evaluated.
     *
     * @return array{0: bool, 1: mixed}
     */
    private function evaluate(Expr $expr): array
    {
        if ($expr instanceof Node\Scalar\String_ || $expr instanceof Node\Scalar\Int_ || $expr instanceof Node\Scalar\Float_) {
            return [true, $expr->value];
        }

        if ($expr instanceof Expr\ClassConstFetch && $expr->class instanceof Node\Name && $expr->name instanceof Node\Identifier) {
            $class = ltrim($expr->class->toString(), '\\');
            if ($expr->name->toString() === 'class') {
                return [true, $class];
            }
            $constant = $class.'::'.$expr->name->toString();

            return defined($constant) ? [true, constant($constant)] : [false, null];
        }

        if ($expr instanceof Expr\Array_) {
            $values = [];
            foreach ($expr->items as $item) {
                if (! $item instanceof Node\ArrayItem || $item->unpack) {
                    return [false, null];
                }
                [$ok, $value] = $this->evaluate($item->value);
                if (! $ok) {
                    return [false, null];
                }
                if ($item->key) {
                    [$keyOk, $key] = $this->evaluate($item->key);
                    if (! $keyOk) {
                        return [false, null];
                    }
                    $values[$key] = $value;
                } else {
                    $values[] = $value;
                }
            }

            return [true, $values];
        }

        if ($expr instanceof Expr\BinaryOp\Concat) {
            [$okLeft, $left] = $this->evaluate($expr->left);
            [$okRight, $right] = $this->evaluate($expr->right);

            return $okLeft && $okRight && is_scalar($left) && is_scalar($right) ? [true, $left.$right] : [false, null];
        }

        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Node\Name) {
            $function = strtolower(ltrim($expr->name->toString(), '\\'));
            $args = [];
            foreach ($expr->args as $arg) {
                if (! $arg instanceof Node\Arg) {
                    return [false, null];
                }
                [$ok, $value] = $this->evaluate($arg->value);
                if (! $ok) {
                    return [false, null];
                }
                $args[] = $value;
            }

            return match (true) {
                $function === 'implode' && count($args) === 2 && is_array($args[1]) => [true, implode((string) $args[0], $args[1])],
                $function === 'array_keys' && count($args) === 1 && is_array($args[0]) => [true, array_keys($args[0])],
                $function === 'array_values' && count($args) === 1 && is_array($args[0]) => [true, array_values($args[0])],
                default => [false, null],
            };
        }

        return [false, null];
    }

    private function compact(string $php): string
    {
        $php = preg_replace('/\s+/', ' ', $php);
        $php = preg_replace('/\\\\?Illuminate\\\\Validation\\\\Rule::/', 'Rule::', $php);
        $php = preg_replace('/\\\\?Illuminate\\\\Validation\\\\Rules\\\\/', '', $php);

        return preg_replace('/\\\\?App\\\\(?:[A-Za-z]+\\\\)*([A-Za-z]+)::/', '$1::', $php);
    }

    /** What the action answers with, read from its body. */
    private function responseKind(Stmt\ClassMethod $method): string
    {
        $code = $this->printer->prettyPrint($method->stmts ?? []);

        return match (true) {
            (bool) preg_match('/Inertia::render|inertia\(/', $code) => 'inertia',
            (bool) preg_match('/->(download|stream|streamDownload)\(|Pdf::|->pdf\(|response\(\)->file|(?<!request)->file\(/', $code) => 'file',
            (bool) preg_match('/response\(\)->json|->json\(|JsonResponse|Resource::|::collection\(/', $code) => 'json',
            (bool) preg_match('/redirect\(|back\(\)|->route\(|to_route\(|Redirect::/', $code) => 'redirect',
            (bool) preg_match('/view\(/', $code) => 'html',
            default => 'unknown',
        };
    }

    private function methodNode(string $class, string $method): ?Stmt\ClassMethod
    {
        $file = (new ReflectionClass($class))->getFileName();
        if (! $file || ! is_file($file)) {
            return null;
        }

        if (! isset($this->files[$file])) {
            $traverser = new NodeTraverser(new NameResolver);
            $this->files[$file] = $traverser->traverse($this->parser->parse(file_get_contents($file)) ?? []);
        }

        $short = (new ReflectionClass($class))->getShortName();
        foreach ($this->finder->findInstanceOf($this->files[$file], Stmt\Class_::class) as $classNode) {
            if ($classNode->name?->toString() !== $short) {
                continue;
            }
            foreach ($classNode->getMethods() as $node) {
                if ($node->name->toString() === $method) {
                    return $node;
                }
            }
        }

        // Methods from traits used by the class.
        foreach ((new ReflectionClass($class))->getTraitNames() as $trait) {
            if (method_exists($trait, $method)) {
                $traitFile = (new ReflectionClass($trait))->getFileName();
                if ($traitFile && $traitFile !== $file) {
                    $node = $this->traitMethodNode($trait, $method);
                    if ($node) {
                        return $node;
                    }
                }
            }
        }

        return null;
    }

    private function traitMethodNode(string $trait, string $method): ?Stmt\ClassMethod
    {
        $file = (new ReflectionClass($trait))->getFileName();
        $traverser = new NodeTraverser(new NameResolver);
        $this->files[$file] ??= $traverser->traverse($this->parser->parse(file_get_contents($file)) ?? []);
        foreach ($this->finder->findInstanceOf($this->files[$file], Stmt\Trait_::class) as $traitNode) {
            foreach ($traitNode->getMethods() as $node) {
                if ($node->name->toString() === $method) {
                    return $node;
                }
            }
        }

        return null;
    }

    /** Merge rule maps; a field seen twice keeps the union of its rules (conditional rules). */
    private function merge(array $a, array $b): array
    {
        foreach ($b as $field => $rules) {
            $a[$field] = array_values(array_unique(array_merge($a[$field] ?? [], $rules)));
        }

        return $a;
    }
}
