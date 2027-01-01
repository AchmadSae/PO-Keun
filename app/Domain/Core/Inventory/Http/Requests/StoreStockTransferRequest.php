<?php

namespace App\Domain\Core\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating a stock transfer from the current outlet, on the dashboard and in /api/v1. */
class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to_outlet_id' => ['required', 'integer', 'exists:outlets,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ];
    }
}
