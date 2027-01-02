<?php

namespace App\Domain\Core\Audit\Http\Resources;

use App\Domain\Core\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'module' => $this->module,
            'target_label' => $this->target_label,
            'description' => $this->description,
            'user' => $this->user?->only(['id', 'name', 'email']),
            'created_at' => $this->created_at,
        ];
    }
}
