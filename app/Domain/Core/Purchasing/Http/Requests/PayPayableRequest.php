<?php

namespace App\Domain\Core\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Paying a supplier debt, on the dashboard and in /api/v1. */
class PayPayableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'paid_at' => ['required', 'date'],
            'method' => ['required', 'string', 'max:30'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
