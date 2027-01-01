<?php

namespace App\Domain\Retail\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating and updating a selling unit, on the dashboard and in /api/v1. */
class ProductUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'conversion_factor' => ['required', 'integer', 'min:1'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:255'],
        ];
    }
}
