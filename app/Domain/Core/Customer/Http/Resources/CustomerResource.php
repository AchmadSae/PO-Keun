<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A customer with the loyalty figures of the whole store; `segments` only on its own page.
 *
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'no_telp' => (string) $this->no_telp,
            'address' => $this->address,
            'province' => $this->region('province'),
            'regency' => $this->region('regency'),
            'district' => $this->region('district'),
            'village' => $this->region('village'),
            'is_loyalty_member' => (bool) $this->is_loyalty_member,
            'member_code' => $this->member_code,
            'loyalty_tier' => $this->loyalty_tier,
            'loyalty_points' => (int) $this->loyalty_points,
            'loyalty_total_spent' => (int) $this->loyalty_total_spent,
            'loyalty_transaction_count' => (int) $this->loyalty_transaction_count,
            'loyalty_member_since' => $this->loyalty_member_since,
            'last_purchase_at' => $this->last_purchase_at,
            'created_at' => $this->created_at,
            'segments' => $this->whenLoaded('segments', fn () => $this->segments->sortBy('name')->values()->map(fn ($segment) => [
                ...$segment->only(['id', 'name', 'type']),
                'source' => $segment->pivot->source,
            ])),
        ];
    }

    /** @scramble-return array{code: string, name: string|null}|null */
    private function region(string $level): ?array
    {
        $code = $this->resource->{"{$level}_id"};

        return $code === null ? null : ['code' => (string) $code, 'name' => $this->resource->{"{$level}_name"}];
    }
}
