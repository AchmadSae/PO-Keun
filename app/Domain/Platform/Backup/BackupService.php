<?php

namespace App\Domain\Platform\Backup;

use App\Domain\Platform\Models\BackupRun;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Per-database backups, retention and restore drills (P6-04, ADR-0002, docs/runbooks/cutover-recovery.md §2).
 *
 * One tenant (or the central database) per run, so a failure never touches another tenant's backup and a
 * dump never carries another tenant's data. A run is recorded in `backup_runs` before it starts and is
 * either completed (dump verified readable, checksum and size stored) or failed (with a safe summary).
 * Dumps are written through a temporary file, then copied to the backup disk.
 */
class BackupService
{
    public function __construct(private readonly DatabaseDumper $dumper) {}

    public function backupCentral(): BackupRun
    {
        return $this->run(BackupRun::SCOPE_CENTRAL, null, (string) config('database.connections.central.database'));
    }

    public function backupTenant(Tenant $tenant): BackupRun
    {
        return $this->run(BackupRun::SCOPE_TENANT, $tenant->getTenantKey(), $tenant->database()->getName(), $tenant);
    }

    /**
     * Delete dumps older than the retention, except the newest completed backup of each database
     * (a database that stopped backing up still keeps its last good copy). The row stays as history.
     *
     * @return int number of backups whose files were deleted
     */
    public function prune(): int
    {
        $cutoff = now()->subDays((int) config('backup.retention_days'));
        $disk = $this->disk();
        $pruned = 0;

        BackupRun::query()
            ->where('status', BackupRun::STATUS_COMPLETED)
            ->whereNull('pruned_at')
            ->where('finished_at', '<', $cutoff)
            ->orderBy('id')
            ->each(function (BackupRun $run) use ($disk, &$pruned) {
                $newer = BackupRun::query()
                    ->where('scope', $run->scope)
                    ->where('tenant_id', $run->tenant_id)
                    ->where('status', BackupRun::STATUS_COMPLETED)
                    ->whereNull('pruned_at')
                    ->where('finished_at', '>', $run->finished_at)
                    ->exists();

                if (! $newer) {
                    return;
                }

                foreach (array_filter([$run->path, $run->files_path]) as $path) {
                    $disk->delete($path);
                }

                $run->update(['pruned_at' => now()]);
                $pruned++;
            });

        return $pruned;
    }

    /**
     * Restore drill: restore the newest completed backup of a tenant into a throwaway database,
     * check it is a real tenant database, drop it, and stamp the backup as verified.
     *
     * @throws BackupException when there is no backup or the restore does not produce a tenant database
     */
    public function drill(string $tenantId): BackupRun
    {
        $run = BackupRun::query()
            ->where('scope', BackupRun::SCOPE_TENANT)
            ->where('tenant_id', $tenantId)
            ->where('status', BackupRun::STATUS_COMPLETED)
            ->whereNull('pruned_at')
            ->latest('finished_at')
            ->first();

        if (! $run) {
            throw new BackupException("No completed backup of tenant {$tenantId} to restore.");
        }

        $tmp = $this->tempDir();
        $database = 'pos_drill_'.Str::lower(Str::random(10));

        try {
            $file = $tmp.'/restore.dump';
            $this->download($run->path, $file);

            if (hash_file('sha256', $file) !== $run->checksum) {
                throw new BackupException('The stored dump does not match its checksum.');
            }

            $this->dumper->restoreIntoNew($file, $database);

            $tables = (int) $this->dumper->scalar($database, "select count(*) from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE'");
            $migrations = (int) $this->dumper->scalar($database, 'select count(*) from migrations');
            $this->dumper->scalar($database, 'select count(*) from users');

            if ($tables === 0 || $migrations === 0) {
                throw new BackupException('The restored database is not a tenant database (no tables or migrations).');
            }

            $run->update(['verified_at' => now(), 'verified_note' => "restore ok: {$tables} tables, {$migrations} migrations"]);
        } finally {
            $this->dumper->drop($database);
            File::deleteDirectory($tmp);
        }

        return $run->fresh();
    }

    private function run(string $scope, ?string $tenantId, string $database, ?Tenant $tenant = null): BackupRun
    {
        $run = BackupRun::query()->create([
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'database' => $database,
            'status' => BackupRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $tmp = $this->tempDir();

        try {
            $dump = $tmp.'/db.dump';
            $this->dumper->dump($database, $dump);
            $this->dumper->verifyArchive($dump);

            $base = now()->format('Y/m/d').'/'.($tenantId ?? 'central').'-'.now()->format('His');
            $size = $this->upload($dump, $base.'.dump');
            $filesPath = null;

            if ($tenant && ($archive = $this->archiveTenantFiles($tenant, $tmp))) {
                $filesPath = $base.'-files.tar.gz';
                $size += $this->upload($archive, $filesPath);
            }

            $run->update([
                'status' => BackupRun::STATUS_COMPLETED,
                'path' => $base.'.dump',
                'files_path' => $filesPath,
                'size_bytes' => $size,
                'checksum' => hash_file('sha256', $dump),
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $summary = $e instanceof BackupException ? $e->getMessage() : 'Backup failed: '.class_basename($e);
            Log::error('Backup failed', ['scope' => $scope, 'tenant' => $tenantId, 'summary' => $summary]);
            $run->update(['status' => BackupRun::STATUS_FAILED, 'error_summary' => mb_substr($summary, 0, 500), 'finished_at' => now()]);
        } finally {
            File::deleteDirectory($tmp);
        }

        return $run->fresh();
    }

    /** Copy a local file to the backup disk and make sure it arrived whole. Returns its size. */
    private function upload(string $file, string $path): int
    {
        $stream = fopen($file, 'rb');

        try {
            $this->disk()->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }

        if ($this->disk()->size($path) !== filesize($file)) {
            throw new BackupException('The backup disk holds a different size than the dump.');
        }

        return filesize($file);
    }

    private function download(string $path, string $file): void
    {
        $in = $this->disk()->readStream($path);
        $out = fopen($file, 'wb');

        try {
            stream_copy_to_stream($in, $out);
        } finally {
            fclose($out);
            is_resource($in) && fclose($in);
        }
    }

    /** tar.gz of storage/tenant<slug>/ (uploads), or null when the tenant has none. */
    private function archiveTenantFiles(Tenant $tenant, string $tmp): ?string
    {
        $dir = rtrim((string) config('backup.tenant_files_root'), '/\\').DIRECTORY_SEPARATOR.config('tenancy.filesystem.suffix_base').$tenant->getTenantKey();

        if (! is_dir($dir) || File::allFiles($dir) === []) {
            return null;
        }

        $archive = $tmp.'/files.tar.gz';
        $process = new Process(['tar', '-czf', $archive, '-C', $dir, '.'], null, null, null, (float) config('backup.timeout_seconds'));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new BackupException('Archiving tenant files failed.');
        }

        return $archive;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('backup.disk'));
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pokeun-backup-'.Str::random(12);
        File::makeDirectory($dir, 0700, true);

        return $dir;
    }
}
