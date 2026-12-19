<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Fnb\Repositories\TableRepository;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Illuminate\Support\Str;

class TableService
{
    /** Session validity when the tenant has not set `fnb.qr_session_ttl_seconds` in tenant_profiles.config. */
    private const DEFAULT_SESSION_TTL_SECONDS = 3600;

    public function __construct(
        private readonly TableRepository $tableRepository,
        private readonly TableSessionRepository $sessionRepository,
        private readonly CapabilityChecker $capabilities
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

        $ttlSeconds = (int) $this->capabilities->config('fnb.qr_session_ttl_seconds', self::DEFAULT_SESSION_TTL_SECONDS);

        // create new session
        $new = $this->sessionRepository->create([
            'table_id' => $table->id,
            'session_uuid' => Str::uuid()->toString(),
            'status' => 'ordering',
            'expires_at' => now()->addSeconds($ttlSeconds),
        ]);

        return $new;
    }
}
