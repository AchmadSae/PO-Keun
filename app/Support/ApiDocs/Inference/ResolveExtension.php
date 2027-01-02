<?php

namespace App\Support\ApiDocs\Inference;

use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Infer\Services\ReferenceTypeResolver;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Reference\MethodCallReferenceType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/** `...(new SomeResource($model))->resolve()` in a response has the fields of SomeResource::toArray(). */
class ResolveExtension implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(JsonResource::class) && ! $type->isInstanceOf(ResourceCollection::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if ($event->name !== 'resolve') {
            return null;
        }

        return ReferenceTypeResolver::getInstance()->resolve(
            $event->scope,
            new MethodCallReferenceType($event->getInstance(), 'toArray', []),
        );
    }
}
