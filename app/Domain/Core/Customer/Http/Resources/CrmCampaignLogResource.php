<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\CustomerCampaignLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The message of a campaign to one customer.
 *
 * @mixin CustomerCampaignLog
 */
class CrmCampaignLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'campaign_id' => $this->customer_campaign_id,
            'customer' => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name, 'no_telp' => (string) $this->customer->no_telp] : null,
            'channel' => $this->channel,
            'status' => $this->status,
            /** @var string|null */
            'invoice' => $this->payload['invoice'] ?? null,
            /** @var string|null */
            'message' => $this->payload['message'] ?? null,
            /** @var string|null */
            'whatsapp_url' => $this->payload['whatsapp_url'] ?? null,
            'sent_at' => $this->sent_at,
        ];
    }
}
