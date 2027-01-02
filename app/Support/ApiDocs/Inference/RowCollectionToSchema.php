<?php

namespace App\Support\ApiDocs\Inference;

use Dedoc\Scramble\Extensions\TypeToSchemaExtension;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\Type as OpenApiType;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Type;

/** {"data": [row, …]}. Scramble itself only documents collections of resource classes. */
class RowCollectionToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof Generic && $type->name === RowCollection::class;
    }

    /** @param Generic $type */
    public function toSchema(Type $type): OpenApiType
    {
        return $this->openApiTransformer->transform(new KeyedArrayType([
            new ArrayItemType_('data', new ArrayType($type->templateTypes[0])),
        ]));
    }

    /** @param Generic $type */
    public function toResponse(Type $type): Response
    {
        return Response::make(200)->setContent('application/json', Schema::fromType($this->toSchema($type)));
    }
}
