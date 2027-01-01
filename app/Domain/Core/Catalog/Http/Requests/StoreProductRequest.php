<?php

namespace App\Domain\Core\Catalog\Http\Requests;

/** Creating a product, on the dashboard and in /api/v1: also sets its opening stock. */
class StoreProductRequest extends ProductRequest
{
    public function rules(): array
    {
        return [
            ...$this->productRules(),
            'stock' => ['required', 'integer', 'min:0'],
        ];
    }
}
