<?php

namespace App\Domain\Core\Outlet\Http\Resources;

use App\Domain\Core\Outlet\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An outlet; `user_ids` and `profile_histories` only on its own page.
 *
 * @mixin Outlet
 */
class OutletResource extends JsonResource
{
    private bool $detailed = false;

    public function detailed(): static
    {
        $this->detailed = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'business_profile' => $this->business_profile,
            'is_default' => $this->is_default,
            'active' => $this->active,
            /** @var int|null */
            'users_count' => $this->users_count,
            $this->mergeWhen($this->detailed, fn () => $this->details()),
        ];
    }

    private function details(): array
    {
        return [
            /** @var list<int> */
            'user_ids' => $this->users()->pluck('users.id')->all(),
            /** @var list<array{from_profile: string|null, to_profile: string|null, changed_by: string|null, changed_at: string|null}> */
            'profile_histories' => $this->profileHistories()->with('changedBy:id,name')->limit(10)->get()
                ->map(fn ($history) => [
                    'from_profile' => $history->from_profile,
                    'to_profile' => $history->to_profile,
                    'changed_by' => $history->changedBy?->name,
                    'changed_at' => $history->changed_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
