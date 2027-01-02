<?php

namespace App\Http\Resources;

use App\Support\Auth\AccessGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/** @mixin Role */
class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            /** @var list<string> */
            'permissions' => $this->permissions->pluck('name')->sort()->values(),
            'users_count' => $this->whenCounted('users'),
            // super-admin has every permission and cannot be changed or deleted.
            'locked' => $this->name === AccessGuard::SUPER_ADMIN,
        ];
    }
}
