<?php

namespace App\Domain\Core\Customer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Recording a payment of a receivable, on the dashboard and in /api/v1. */
class PayReceivableRequest extends FormRequest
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
