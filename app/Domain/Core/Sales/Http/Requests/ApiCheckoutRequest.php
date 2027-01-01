<?php

namespace App\Domain\Core\Sales\Http\Requests;

/** Checkout over /api/v1: same input, and a missing due date is a field error. */
class ApiCheckoutRequest extends CheckoutRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'due_date' => ['required_if_accepted:pay_later', 'nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'due_date.required_if_accepted' => 'Tanggal jatuh tempo wajib diisi untuk nota barang.',
        ];
    }
}
