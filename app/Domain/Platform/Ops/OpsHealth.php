<?php

namespace App\Domain\Platform\Ops;

use App\Domain\Platform\Models\BackupRun;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Basic production health (P6-04), read-only, central database and cache only.
 * Each check is ['key', 'status' (ok|warn|fail), 'message']. `fail` means someone must act now
 * (ops:check exits 1 and alerts); `warn` is worth a look.
 */
class OpsHealth
{
    public const HEARTBEAT_KEY = 'platform.scheduler.heartbeat';

    /** Tenants whose data must be backed up: everything but those still being provisioned or archived. */
    public static function backedUpTenantStatuses(): array
    {
        return [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED];
    }

    /** @return array<int, array{key: string, status: string, message: string}> */
    public function checks(): array
    {
        $statuses = $this->backupStatuses();
        $stale = collect($statuses)->filter(fn (array $s, string $key) => $key !== 'central' && in_array($s['status'], ['stale', 'missing'], true))->keys()->all();
        $failedLast = collect($statuses)->filter(fn (array $s) => $s['status'] === 'failed')->keys()->all();

        return [
            $this->check('backup.central', ($statuses['central']['status'] ?? 'missing') === 'ok' ? 'ok' : (in_array($statuses['central']['status'] ?? 'missing', ['stale', 'missing'], true) ? 'fail' : 'warn'),
                'Backup database pusat: '.($statuses['central']['status'] ?? 'missing')),
            $this->check('backup.tenants', $stale ? 'fail' : ($failedLast ? 'warn' : 'ok'),
                $stale ? 'Tenant tanpa backup segar: '.implode(', ', $stale) : ($failedLast ? 'Backup terakhir gagal (ada yang lebih lama berhasil): '.implode(', ', $failedLast) : 'Semua tenant punya backup segar.')),
            $this->scheduler(),
            $this->failedJobs(),
            $this->restoreDrill(),
        ];
    }

    /**
     * Backup state per tenant slug plus 'central': ok | stale | missing | failed, with the newest completed backup.
     *
     * @return array<string, array{status: string, finished_at: ?string, size_bytes: ?int, verified_at: ?string, error: ?string}>
     */
    public function backupStatuses(): array
    {
        $completed = BackupRun::query()
            ->where('status', BackupRun::STATUS_COMPLETED)
            ->orderBy('scope')->orderBy('tenant_id')->orderByDesc('finished_at')
            ->distinct('scope', 'tenant_id')
            ->get()
            ->keyBy(fn (BackupRun $run) => $run->scope === BackupRun::SCOPE_CENTRAL ? 'central' : $run->tenant_id);

        $latest = BackupRun::query()
            ->orderBy('scope')->orderBy('tenant_id')->orderByDesc('id')
            ->distinct('scope', 'tenant_id')
            ->get()
            ->keyBy(fn (BackupRun $run) => $run->scope === BackupRun::SCOPE_CENTRAL ? 'central' : $run->tenant_id);

        $subjects = Tenant::query()->whereIn('status', self::backedUpTenantStatuses())->get()->keyBy('id')->map(fn (Tenant $t) => $t->created_at)->all();
        $subjects = ['central' => null] + $subjects;
        $limit = now()->subHours((int) config('backup.stale_after_hours'));
        $result = [];

        foreach ($subjects as $key => $createdAt) {
            $ok = $completed->get($key);
            $last = $latest->get($key);
            $status = match (true) {
                $ok && $ok->finished_at->gte($limit) => $last && $last->status === BackupRun::STATUS_FAILED && $last->id > $ok->id ? 'failed' : 'ok',
                $ok !== null => 'stale',
                $createdAt !== null && $createdAt->gte($limit) => 'ok', // created inside the window: its first nightly run is not due yet
                default => 'missing',
            };

            $result[$key] = [
                'status' => $status,
                'finished_at' => $ok?->finished_at?->toIso8601String(),
                'size_bytes' => $ok?->size_bytes,
                'verified_at' => $ok?->verified_at?->toIso8601String(),
                'error' => $last && $last->status === BackupRun::STATUS_FAILED ? $last->error_summary : null,
            ];
        }

        return $result;
    }

    private function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);

        if ($beat === null) {
            return $this->check('scheduler', 'warn', 'Scheduler belum pernah tercatat berjalan (schedule:run).');
        }

        $minutes = (int) floor((now()->timestamp - (int) $beat) / 60);

        return $minutes > (int) config('backup.scheduler_stale_minutes')
            ? $this->check('scheduler', 'fail', "Scheduler berhenti {$minutes} menit lalu.")
            : $this->check('scheduler', 'ok', 'Scheduler berjalan.');
    }

    private function failedJobs(): array
    {
        if (! Schema::connection('central')->hasTable('failed_jobs')) {
            return $this->check('failed_jobs', 'ok', 'Tidak ada tabel failed_jobs.');
        }

        $count = DB::connection('central')->table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return $this->check('failed_jobs', $count > 0 ? 'warn' : 'ok', $count > 0 ? "{$count} job gagal dalam 24 jam terakhir." : 'Tidak ada job gagal dalam 24 jam terakhir.');
    }

    private function restoreDrill(): array
    {
        $last = BackupRun::query()->whereNotNull('verified_at')->max('verified_at');
        $days = (int) config('backup.drill_warn_after_days');

        if ($last === null || now()->subDays($days)->gt($last)) {
            return $this->check('restore_drill', 'warn', "Belum ada latihan restore dalam {$days} hari (backups:drill <tenant>).");
        }

        return $this->check('restore_drill', 'ok', 'Latihan restore terakhir: '.Carbon::parse($last)->toDateString().'.');
    }

    private function check(string $key, string $status, string $message): array
    {
        return compact('key', 'status', 'message');
    }
}
