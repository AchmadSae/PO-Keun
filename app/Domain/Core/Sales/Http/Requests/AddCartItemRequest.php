<?php

namespace App\Domain\Core\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'product_variant_id' => ['nullable', 'integer'],
            'product_unit_id' => ['nullable', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
        ];
    }
}
