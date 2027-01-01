<?php

namespace App\Domain\Core\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating a purchase order, on the dashboard and in /api/v1. */
class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'document_number' => ['nullable', 'string', 'max:100', 'unique:purchase_orders,document_number'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty_ordered' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }
}
