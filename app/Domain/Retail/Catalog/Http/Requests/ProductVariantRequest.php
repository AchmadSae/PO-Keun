<?php

namespace App\Domain\Retail\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating and updating a product variant, on the dashboard and in /api/v1. */
class ProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sku' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:255'],
            'buy_price' => ['required', 'integer', 'min:0'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*.product_attribute_id' => ['required', 'integer', 'exists:retail_product_attributes,id'],
            'attributes.*.value' => ['required', 'string', 'max:255'],
        ];
    }
}
