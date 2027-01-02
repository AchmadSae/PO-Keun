<?php

namespace App\Domain\Fnb\Http\Resources;

use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\TableManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A table to manage, with the link its QR code opens.
 *
 * @mixin Table
 */
class TableResource extends JsonResource
{
    /** @return array{id: int, outlet_id: int, name: string, capacity: int, location: string|null, status: string, is_active: bool, qr_uuid: string, order_url: string, has_open_session: bool} */
    public function toArray(Request $request): array
    {
        return app(TableManagementService::class)->payload($this->resource);
    }
}
