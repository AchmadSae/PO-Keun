<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Backup\BackupException;
use App\Domain\Platform\Backup\BackupService;
use Illuminate\Console\Command;

/** Restore drill for one tenant (P6-04): newest backup into a throwaway database, checked, then dropped. */
class BackupsDrill extends Command
{
    protected $signature = 'backups:drill {tenant : Tenant slug}';

    protected $description = 'Restore the newest backup of a tenant into a throwaway database and verify it';

    public function handle(BackupService $backups): int
    {
        try {
            $run = $backups->drill($this->argument('tenant'));
        } catch (BackupException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("[{$run->tenant_id}] {$run->path}: {$run->verified_note}");

        return self::SUCCESS;
    }
}
