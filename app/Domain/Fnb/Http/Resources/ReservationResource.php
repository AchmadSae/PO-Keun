<?php

namespace App\Domain\Fnb\Http\Resources;

use App\Domain\Fnb\Models\FnbReservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FnbReservation */
class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'table' => $this->table?->only(['id', 'name']),
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'party_size' => $this->party_size,
            'reserved_at' => $this->reserved_at,
            'ends_at' => $this->endsAt(),
            'duration_minutes' => $this->duration_minutes,
            'status' => $this->status,
        ];
    }
}
