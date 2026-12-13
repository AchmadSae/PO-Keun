<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Runs a tenant-scoped artisan command for every active tenant, one tenant at a time,
 * with tenancy initialized (ADR-0002 rule 7). A failure in one tenant (an exception or a
 * non-zero exit code) is reported and does not stop the others.
 */
class TenantsRunScheduled extends Command
{
    protected $signature = 'tenants:each {commandName : Artisan command to run inside each active tenant}';

    protected $description = 'Run an artisan command inside every active tenant';

    public function handle(): int
    {
        $failures = 0;

        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->orderBy('id')->each(function (Tenant $tenant) use (&$failures) {
            try {
                $exitCode = $tenant->run(fn () => Artisan::call($this->argument('commandName')));

                if ($exitCode !== self::SUCCESS) {
                    $failures++;
                    $this->error("[{$tenant->id}] failed: exit code {$exitCode}");

                    return;
                }

                $this->line("[{$tenant->id}] ok");
            } catch (Throwable $e) {
                $failures++;
                report($e);
                $this->error("[{$tenant->id}] failed: ".class_basename($e));
            }
        });

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
