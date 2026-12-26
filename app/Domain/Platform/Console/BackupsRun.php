<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Audit\IdentifiesOperator;
use App\Domain\Platform\Backup\BackupService;
use App\Domain\Platform\Models\BackupRun;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Ops\OpsHealth;
use Illuminate\Console\Command;

/**
 * Nightly backup (P6-04): the central database and every tenant database, one at a time, then
 * retention. A failure is recorded and reported, and never stops the others. Run
 * `backups:run --tenant=<slug>` before `tenants:migrate` (cutover-recovery.md §2).
 */
class BackupsRun extends Command
{
    use IdentifiesOperator;

    protected $signature = 'backups:run {--tenant= : Back up only this tenant (no central dump, no pruning)} {--operator= : Email of the platform operator running this (audit log); default: your user@host}';

    protected $description = 'Back up the central database and every tenant database, then prune old backups';

    public function handle(BackupService $backups): int
    {
        $slug = $this->option('tenant');
        $runs = [];

        // The nightly scheduler passes neither option: its events stay `system`. A run by hand is attributed.
        $manual = $slug || $this->option('operator');

        if ($manual && ! $this->identifyOperator()) {
            return self::FAILURE;
        }

        if ($slug) {
            $tenant = Tenant::query()->find($slug);

            if (! $tenant) {
                $this->error("Tenant {$slug} not found.");

                return self::FAILURE;
            }

            $runs[] = $backups->backupTenant($tenant);
        } else {
            $runs[] = $backups->backupCentral();

            Tenant::query()->whereIn('status', OpsHealth::backedUpTenantStatuses())->orderBy('id')->each(function (Tenant $tenant) use ($backups, &$runs) {
                $runs[] = $backups->backupTenant($tenant);
            });

            $this->line('Pruned '.$backups->prune().' expired backup(s).');
        }

        $failed = 0;

        foreach ($runs as $run) {
            $label = $run->scope === BackupRun::SCOPE_CENTRAL ? 'central' : $run->tenant_id;

            if ($run->status === BackupRun::STATUS_COMPLETED) {
                $this->line(sprintf('[%s] ok %s (%s)', $label, $run->path, number_format($run->size_bytes / 1024 / 1024, 2).' MB'));
            } else {
                $failed++;
                $this->error("[{$label}] failed: {$run->error_summary}");
            }
        }

        if ($manual) {
            $this->audit('backup.run', $slug ?: null, [
                'scope' => $slug ? 'tenant' : 'all',
                'completed' => count($runs) - $failed,
                'failed' => $failed,
            ]);
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
