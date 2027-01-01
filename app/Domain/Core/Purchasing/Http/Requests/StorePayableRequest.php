<?php

namespace App\Domain\Core\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Entering a supplier debt by hand, on the dashboard and in /api/v1. */
class StorePayableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'total' => ['required', 'numeric', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string'],
        ];
    }
}
