<?php

namespace App\Domain\Fnb\Repositories;

use App\Domain\Fnb\Models\Table;

class TableRepository
{
    /** The table a QR code opens; a deactivated table opens nothing (P6-11). */
    public function findByQrUuid(string $uuid): ?Table
    {
        return Table::where('qr_uuid', $uuid)
            ->where('status', '!=', Table::STATUS_INACTIVE)
            ->first();
    }

    public function find(int $id): ?Table
    {
        return Table::find($id);
    }

    public function create(array $data): Table
    {
        return Table::create($data);
    }
}
