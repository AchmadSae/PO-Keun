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
    public function toArray(Request $request): array
    {
        return app(TableManagementService::class)->payload($this->resource);
    }
}
