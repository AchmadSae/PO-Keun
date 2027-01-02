<?php

namespace App\Domain\Fnb\Http\Requests;

use App\Domain\Fnb\Services\QrOrderService;
use App\Domain\Fnb\Support\TenantTime;
use App\Domain\Shared\Sales\LineExtras;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An order from a table's QR code. The sender is anonymous, so no customer can be named and prices are never read. */
class PublicCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('pickup_at')) {
            $this->merge(['pickup_at' => TenantTime::withOffset($this->input('pickup_at'))]);
        }
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.modifier_ids' => ['nullable', 'array'],
            'items.*.modifier_ids.*' => ['integer', 'exists:modifiers,id'],
            'items.*.note' => ['nullable', 'string', 'max:'.LineExtras::NOTE_MAX],
            'payment_method' => ['required', Rule::in(['cash', ...array_column(app(QrOrderService::class)->onlineGateways(), 'value')])],
            'pickup_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
