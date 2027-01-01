<?php

namespace App\Domain\Core\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating and updating a supplier, on the dashboard and in /api/v1. */
class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string'],
        ];
    }
}
