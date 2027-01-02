<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\CustomerSegment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A group of customers, filled by hand or by a rule.
 *
 * @mixin CustomerSegment
 */
class CustomerSegmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'description' => $this->description,
            'auto_rule_type' => $this->auto_rule_type,
            /** @var array<string, int|string|bool|null>|null */
            'rule_config' => $this->rule_config,
            'members_count' => $this->whenCounted('memberships'),
            'created_at' => $this->created_at,
        ];
    }
}
