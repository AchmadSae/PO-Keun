<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Audit\IdentifiesOperator;
use App\Domain\Platform\Backup\BackupException;
use App\Domain\Platform\Backup\BackupService;
use Illuminate\Console\Command;

/** Restore drill for one tenant (P6-04): newest backup into a throwaway database, checked, then dropped. */
class BackupsDrill extends Command
{
    use IdentifiesOperator;

    protected $signature = 'backups:drill {tenant : Tenant slug} {--operator= : Email of the platform operator running this (audit log); default: your user@host}';

    protected $description = 'Restore the newest backup of a tenant into a throwaway database and verify it';

    public function handle(BackupService $backups): int
    {
        if (! $this->identifyOperator()) {
            return self::FAILURE;
        }

        try {
            $run = $backups->drill($this->argument('tenant'));
        } catch (BackupException $e) {
            $this->audit('backup.drill', $this->argument('tenant'), ['result' => 'failed', 'error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->audit('backup.drill', $run->tenant_id, ['result' => 'ok', 'backup' => $run->path, 'note' => $run->verified_note]);
        $this->info("[{$run->tenant_id}] {$run->path}: {$run->verified_note}");

        return self::SUCCESS;
    }
}
