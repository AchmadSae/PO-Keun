<?php

namespace App\Domain\Core\Sales\Http\Requests;

use App\Domain\Core\Sales\Services\CheckoutInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POS checkout input (P6-10). Shapes and references only: whether the cash covers the
 * total is checked by CheckoutService, because the total is known only after the cart
 * is priced. The dashboard also sends `grand_total` and `change`; they are ignored.
 */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('payment_gateway'))) {
            $this->merge(['payment_gateway' => strtolower($this->input('payment_gateway'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'pay_later' => ['nullable', 'boolean'],
            // Same values as PaymentSetting::GATEWAY_*; written out so Sales does not gain a
            // dependency on Payment (tests/Architecture/core-context-baseline.json).
            'payment_gateway' => ['nullable', 'string', Rule::in(['midtrans', 'xendit', 'bank_transfer'])],
            'due_date' => ['nullable', 'date'],
            'cash' => ['nullable', 'integer', 'min:0'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'shipping_cost' => ['nullable', 'integer', 'min:0'],
            'redeem_points' => ['nullable', 'integer', 'min:0'],
            // A receivable needs someone to bill.
            'customer_id' => ['required_if_accepted:pay_later', 'nullable', 'integer', 'exists:customers,id'],
            'customer_voucher_id' => ['nullable', 'integer', 'exists:customer_vouchers,id'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
        ];
    }

    /**
     * The checkout of the signed-in cashier. $requireStock refuses a sale that would take stock below zero,
     * $requireModifiers one without its required modifiers.
     */
    public function toInput(bool $requireStock = false, bool $requireModifiers = false): CheckoutInput
    {
        return new CheckoutInput(
            cashierId: $this->user()->id,
            payLater: $this->boolean('pay_later'),
            paymentGateway: $this->input('payment_gateway'),
            hasDueDate: $this->filled('due_date'),
            dueDate: $this->input('due_date'),
            manualDiscount: (int) $this->input('discount', 0),
            shippingCost: (int) $this->input('shipping_cost', 0),
            redeemPoints: (int) $this->input('redeem_points', 0),
            cash: (int) $this->input('cash'),
            customerId: $this->input('customer_id'),
            customerLookupId: $this->filled('customer_id') ? $this->integer('customer_id') : null,
            voucherId: $this->filled('customer_voucher_id') ? $this->integer('customer_voucher_id') : null,
            bankAccountId: $this->input('bank_account_id'),
            requireStock: $requireStock,
            requireModifiers: $requireModifiers,
        );
    }

    public function messages(): array
    {
        return ['customer_id.required_if_accepted' => 'Pelanggan wajib dipilih untuk bayar nanti.'];
    }

    public function attributes(): array
    {
        return [
            'cash' => 'uang tunai',
            'discount' => 'diskon',
            'shipping_cost' => 'ongkos kirim',
            'redeem_points' => 'poin',
            'customer_id' => 'pelanggan',
            'customer_voucher_id' => 'voucher',
            'bank_account_id' => 'rekening bank',
            'due_date' => 'tanggal jatuh tempo',
            'payment_gateway' => 'metode pembayaran',
        ];
    }
}
