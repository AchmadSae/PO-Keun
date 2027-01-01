<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\CustomerVoucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A voucher of one customer.
 *
 * @mixin CustomerVoucher
 */
class CustomerVoucherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer?->only(['id', 'name'])),
            'code' => $this->code,
            'name' => $this->name,
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,
            'minimum_order' => $this->minimum_order,
            'is_active' => $this->is_active,
            'is_used' => $this->is_used,
            'status' => $this->currentStatusLabel(),
            'starts_at' => $this->starts_at,
            'expires_at' => $this->expires_at,
            'used_at' => $this->used_at,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
        ];
    }
}
