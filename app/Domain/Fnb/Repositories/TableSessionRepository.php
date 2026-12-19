<?php

namespace App\Domain\Fnb\Repositories;

use App\Domain\Fnb\Models\TableSession;

class TableSessionRepository
{
    public function findBySessionUuid(string $uuid): ?TableSession
    {
        return TableSession::where('session_uuid', $uuid)->first();
    }

    public function create(array $data): TableSession
    {
        return TableSession::create($data);
    }

    public function activeForTable(int $tableId)
    {
        return TableSession::where('table_id', $tableId)
            ->whereIn('status', ['ordering', 'waiting_payment', 'paid', 'serving'])
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest()
            ->first();
    }
}
