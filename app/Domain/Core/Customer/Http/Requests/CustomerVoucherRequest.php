<?php

namespace App\Domain\Core\Customer\Http\Requests;

use App\Domain\Core\Customer\Models\CustomerVoucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Creating and updating a customer voucher, on the dashboard and in /api/v1. */
class CustomerVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('customer_vouchers', 'code')->ignore($this->route('customer_voucher'))],
            'name' => ['required', 'string', 'max:255'],
            'discount_type' => ['required', Rule::in([CustomerVoucher::TYPE_FIXED_AMOUNT, CustomerVoucher::TYPE_PERCENTAGE])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'minimum_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->sometimes('discount_value', 'max:100', fn ($input) => $input->discount_type === CustomerVoucher::TYPE_PERCENTAGE);
    }
}
