<?php

namespace App\Support\ApiDocs;

use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Every HTTP endpoint of the application, described from the registered routes, their middleware and
 * validation rules, plus the curated notes and examples in docs/api/catalog.json.
 */
class EndpointCatalog
{
    /** Routes of tooling, not of the product. */
    public const EXCLUDED = ['_scramble/*', 'docs/api', 'docs/api.json'];

    private array $catalog;

    public function __construct(
        private readonly Router $router,
        private readonly RuleExtractor $rules,
        private readonly ExampleBuilder $examples,
        ?string $catalogFile = null,
    ) {
        $file = $catalogFile ?? base_path('docs/api/catalog.json');
        $this->catalog = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function catalog(): array
    {
        return $this->catalog;
    }

    /** @return list<array<string, mixed>> features with their endpoints, in catalog order */
    public function features(): array
    {
        $features = [];
        foreach ($this->catalog['features'] as $feature) {
            $features[$feature['key']] = $feature + ['endpoints' => []];
        }

        foreach ($this->endpoints() as $endpoint) {
            $features[$endpoint['feature']]['endpoints'][] = $endpoint;
        }

        return array_values(array_filter($features, fn ($f) => $f['endpoints'] !== []));
    }

    /** @return list<array<string, mixed>> */
    public function endpoints(): array
    {
        $aliases = [];
        foreach ($this->router->getMiddleware() as $alias => $class) {
            $aliases[$class] ??= $alias;
        }

        $endpoints = [];
        foreach ($this->router->getRoutes() as $route) {
            if (Str::is(self::EXCLUDED, $route->uri())) {
                continue;
            }

            $endpoint = $this->describe($route, $aliases);
            // Central routes are registered once per central domain (localhost, 127.0.0.1): document one.
            $endpoints[$endpoint['key']] ??= $endpoint;
        }

        $order = array_flip(array_column($this->catalog['features'], 'key'));
        uasort($endpoints, fn ($a, $b) => [$order[$a['feature']], $a['path'], $this->methodOrder($a['method'])]
            <=> [$order[$b['feature']], $b['path'], $this->methodOrder($b['method'])]);

        return array_values($endpoints);
    }

    public static function keyFor(string $method, string $path, string $surface): string
    {
        return $method.' '.($surface === 'central' ? 'central:' : '').$path;
    }

    private function describe(Route $route, array $aliases): array
    {
        $methods = array_values(array_diff($route->methods(), ['HEAD']));
        $method = $methods[0];
        $path = '/'.ltrim($route->uri(), '/');
        $surface = $route->getDomain() || str_starts_with($route->uri(), 'platform') ? 'central' : 'tenant';
        $key = self::keyFor($method, $path, $surface);

        $middleware = $this->middleware($route, $aliases);
        [$class, $action] = $this->action($route);
        $extracted = $class ? $this->rules->forAction($class, $action) : ['rules' => [], 'form_request' => null, 'summary' => null, 'response' => 'unknown'];
        $notes = $this->catalog['endpoints'][$key] ?? [];

        $rules = $extracted['rules'];
        ksort($rules);
        $writes = ! in_array($method, ['GET'], true);
        $body = array_key_exists('body', $notes) ? ($notes['body'] ?? []) : ($writes ? $this->examples->build($rules) : []);
        $multipart = $notes['multipart'] ?? $this->examples->hasFile($body);

        return [
            'key' => $key,
            'feature' => $this->feature($surface, $path),
            'method' => $method,
            'methods' => $methods,
            'path' => $path,
            'surface' => $surface,
            'api' => str_starts_with($route->uri(), 'api/'),
            // The public QR API and webhooks have no session and no CSRF; /api/v1 has both (ADR-0008).
            'stateless' => str_starts_with($route->uri(), 'api/') && ! str_starts_with($route->uri(), 'api/v1/'),
            'name' => $route->getName(),
            'action' => $class ? class_basename($class).'@'.$action : 'Closure',
            'action_class' => $class,
            'params' => $this->params($route),
            'auth' => $this->auth($middleware, $route),
            'permissions' => $middleware['permission'] ?? [],
            'capabilities' => $middleware['capability'] ?? [],
            'flags' => $middleware['flags'],
            'form_request' => $extracted['form_request'] ? class_basename($extracted['form_request']) : null,
            'rules' => $rules,
            'summary' => $notes['summary'] ?? $this->ownSummary($extracted['summary']) ?? $this->guessSummary($route, $action ?? ''),
            'notes' => $notes['notes'] ?? null,
            'response' => $notes['response'] ?? $extracted['response'],
            'query' => $notes['query'] ?? [],
            'headers' => $notes['headers'] ?? [],
            'errors' => $notes['errors'] ?? [],
            'media' => $notes['media'] ?? [],
            'body' => $body,
            'multipart' => $multipart,
            'prerequest' => $notes['prerequest'] ?? [],
            'test' => $notes['test'] ?? [],
        ];
    }

    private function feature(string $surface, string $path): string
    {
        $subject = ($surface === 'central' ? 'central:' : '').$path;
        foreach ($this->catalog['features'] as $feature) {
            foreach ($feature['match'] as $pattern) {
                if (Str::is($pattern, $subject)) {
                    return $feature['key'];
                }
            }
        }

        throw new RuntimeException("No feature in docs/api/catalog.json matches {$subject}. Add it to a feature's \"match\".");
    }

    /** @return array{0: ?string, 1: ?string} */
    private function action(Route $route): array
    {
        $uses = $route->getAction('uses');
        if ($uses instanceof Closure || ! is_string($uses)) {
            return [null, null];
        }

        [$class, $method] = str_contains($uses, '@') ? explode('@', $uses, 2) : [$uses, '__invoke'];

        return [$class, $method];
    }

    /** @return list<array{name: string, optional: bool}> */
    private function params(Route $route): array
    {
        preg_match_all('/\{(\w+)(\?)?\}/', $route->uri(), $matches, PREG_SET_ORDER);

        return array_map(fn ($m) => ['name' => $m[1], 'optional' => isset($m[2]) && $m[2] === '?'], $matches);
    }

    private function middleware(Route $route, array $aliases): array
    {
        $result = ['flags' => [], 'guards' => [], 'guest' => false];

        foreach ($this->router->gatherRouteMiddleware($route) as $entry) {
            if (! is_string($entry)) {
                continue;
            }
            [$name, $params] = array_pad(explode(':', $entry, 2), 2, '');
            $alias = $aliases[$name] ?? class_basename($name);

            match ($alias) {
                'auth', 'Authenticate' => $result['guards'][] = $params ?: 'web',
                'guest', 'RedirectIfAuthenticated' => $result['guest'] = true,
                'permission', 'PermissionMiddleware' => $result['permission'] = array_merge($result['permission'] ?? [], explode('|', $params)),
                'capability', 'EnsureCapability' => $result['capability'] = array_merge($result['capability'] ?? [], explode('|', $params)),
                'role', 'RoleMiddleware' => $result['flags'][] = 'role:'.$params,
                'active_shift', 'EnsureActiveCashierShift' => $result['flags'][] = 'shift kasir aktif',
                'step_up', 'password.confirm', 'EnsureRecentPasswordConfirmation', 'RequirePassword' => $result['flags'][] = 'konfirmasi password terbaru',
                'throttle', 'ThrottleRequests' => $result['flags'][] = 'throttle'.($params ? ':'.$params : ''),
                'signed', 'ValidateSignature' => $result['flags'][] = 'signed URL',
                'verified', 'EnsureEmailIsVerified' => $result['flags'][] = 'email terverifikasi',
                'bot.guard', 'EnsureBotGuard' => $result['flags'][] = 'bot guard',
                'registration.enabled', 'EnsurePublicRegistrationEnabled' => $result['flags'][] = 'registrasi publik aktif',
                'subscription', 'EnsureSubscriptionGrants' => $result['flags'][] = 'langganan aktif',
                default => null,
            };
        }

        foreach (['permission', 'capability'] as $key) {
            if (isset($result[$key])) {
                $result[$key] = array_values(array_unique($result[$key]));
            }
        }
        $result['flags'] = array_values(array_unique($result['flags']));

        return $result;
    }

    private function auth(array $middleware, Route $route): string
    {
        if (in_array('platform', $middleware['guards'], true)) {
            return 'platform';
        }
        if ($middleware['guards'] !== []) {
            return 'session';
        }
        if ($middleware['guest']) {
            return 'guest';
        }

        return str_starts_with($route->uri(), 'api/webhooks') ? 'webhook' : 'public';
    }

    /** A docblock summary, unless it is the boilerplate of a generated resource controller. */
    private function ownSummary(?string $summary): ?string
    {
        if ($summary !== null) {
            $summary = preg_replace('/^[a-z][A-Za-z]+\s*[-:]\s*/', '', $summary); // "holdCart - Hold ..." -> "Hold ..."
            if (preg_match('/^[a-z][A-Za-z]*$/', $summary)) {
                return null; // just the method name
            }
        }

        if ($summary === null || preg_match('/^(Display a listing|Show the form|Store a newly|Display the specified|Update the specified|Remove the specified|Handle an incoming|Display the|Show the|Destroy an|Update the user|Delete the user|Mark the|Send a new|Display the password|Display the registration|Display the login|Display the email)/i', $summary)) {
            return null;
        }

        return rtrim($summary, '.');
    }

    private function guessSummary(Route $route, string $action): string
    {
        $resource = Str::headline(Str::afterLast(Str::beforeLast((string) $route->getName(), '.'), '.'));

        return match ($action) {
            'index' => "Daftar {$resource}",
            'create' => "Form tambah {$resource}",
            'store' => "Simpan {$resource} baru",
            'show' => "Detail {$resource}",
            'edit' => "Form ubah {$resource}",
            'update' => "Ubah {$resource}",
            'destroy' => "Hapus {$resource}",
            default => Str::headline($action ?: (string) $route->getName() ?: 'endpoint'),
        };
    }

    private function methodOrder(string $method): int
    {
        return array_search($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) ?: 9;
    }
}
