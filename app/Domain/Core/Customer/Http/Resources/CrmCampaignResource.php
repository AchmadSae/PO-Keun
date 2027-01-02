<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\CustomerCampaign;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A campaign or reminder; its messages are on their own list.
 *
 * @mixin CustomerCampaign
 */
class CrmCampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'status' => $this->status,
            'channel' => $this->channel,
            'message_template' => $this->message_template,
            /** @var array<string, mixed>|null */
            'audience_filters' => $this->audience_filters,
            'logs_count' => $this->whenCounted('logs'),
            'created_by' => $this->creator?->only(['id', 'name']),
            'created_at' => $this->created_at,
            'processed_at' => $this->processed_at,
        ];
    }
}
