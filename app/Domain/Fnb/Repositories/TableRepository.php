<?php

namespace App\Domain\Fnb\Repositories;

use App\Domain\Fnb\Models\Table;

class TableRepository
{
    public function findByQrUuid(string $uuid): ?Table
    {
        return Table::where('qr_uuid', $uuid)->first();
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
