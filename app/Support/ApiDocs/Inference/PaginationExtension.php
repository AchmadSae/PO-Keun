<?php

namespace App\Support\ApiDocs\Inference;

use App\Support\Api\Pagination;
use Dedoc\Scramble\Infer\Extensions\Event\StaticMethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\StaticMethodReturnTypeExtension;
use Dedoc\Scramble\Infer\Scope\Scope;
use Dedoc\Scramble\Infer\Services\ReferenceTypeResolver;
use Dedoc\Scramble\Support\Type\FunctionType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\GenericClassStringType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\TemplateType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\TypeWalker;
use Dedoc\Scramble\Support\Type\UnknownType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Scramble cannot follow the class name in Pagination::collection($query, $request, SomeResource::class), nor the
 * closure in Pagination::rows(). OpenApiRenderer adds `links` and `meta`, which are the same for every list.
 */
class PaginationExtension implements StaticMethodReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === Pagination::class;
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        return match ($event->getName()) {
            'collection' => $this->collection($event->getArg('resource', 2)),
            'rows' => $this->rows($event->getArg('row', 2), $event->scope),
            default => null,
        };
    }

    private function collection(Type $class): ?Type
    {
        $resource = $class instanceof GenericClassStringType ? $class->type : null;

        return $resource instanceof ObjectType
            ? new Generic(AnonymousResourceCollection::class, [new UnknownType, new UnknownType, $resource])
            : null;
    }

    private function rows(Type $row, Scope $scope): ?Type
    {
        if (! $row instanceof FunctionType) {
            return null;
        }

        // The argument of the closure is a template bound to the model: fn (Customer $customer) => ['id' => $customer->id].
        $shape = (new TypeWalker)->map($row->getReturnType()->clone(), fn (Type $type) => $type instanceof TemplateType && $type->is ? $type->is : $type);

        return new Generic(RowCollection::class, [ReferenceTypeResolver::getInstance()->resolve($scope, $shape)]);
    }
}
