<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Fnb\Repositories\TableRepository;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use Illuminate\Support\Str;

class TableService
{
    public function __construct(
        private readonly TableRepository $tableRepository,
        private readonly TableSessionRepository $sessionRepository
    ) {}

    public function openOrCreateSessionByQr(string $qrUuid)
    {
        $table = $this->tableRepository->findByQrUuid($qrUuid);

        if (! $table) {
            return null;
        }

        $session = $this->sessionRepository->activeForTable($table->id);

        if ($session) {
            return $session;
        }

        // create new session
        $new = $this->sessionRepository->create([
            'table_id' => $table->id,
            'session_uuid' => Str::uuid()->toString(),
            'status' => 'ordering',
        ]);

        return $new;
    }
}
