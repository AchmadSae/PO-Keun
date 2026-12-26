<?php

namespace App\Domain\Platform\Backup;

use PDO;
use PDOException;
use Symfony\Component\Process\Process;

/**
 * pg_dump / pg_restore with the central connection's credentials (the application role has CREATEDB,
 * docker/postgres/init.sql). The password goes through PGPASSWORD, never on the command line, and
 * tool output is cut down to a short stderr line before it is stored.
 */
class PgDumper implements DatabaseDumper
{
    public function dump(string $database, string $file): void
    {
        $this->run([config('backup.pg_dump'), '-Fc', '--no-owner', '--no-privileges', '-f', $file, ...$this->connectionArgs(), '-d', $database], 'pg_dump');

        if (! is_file($file) || filesize($file) === 0) {
            throw new BackupException('pg_dump produced an empty file.');
        }
    }

    public function verifyArchive(string $file): void
    {
        $this->run([config('backup.pg_restore'), '--list', $file], 'pg_restore --list');
    }

    public function restoreIntoNew(string $file, string $database): void
    {
        $this->pdo('postgres')->exec('CREATE DATABASE '.$this->quote($database));

        try {
            $this->run([config('backup.pg_restore'), '--no-owner', '--no-privileges', '--exit-on-error', ...$this->connectionArgs(), '-d', $database, $file], 'pg_restore');
        } catch (BackupException $e) {
            $this->drop($database);

            throw $e;
        }
    }

    public function scalar(string $database, string $sql): string
    {
        try {
            return (string) $this->pdo($database)->query($sql)->fetchColumn();
        } catch (PDOException $e) {
            throw new BackupException('Query on the restored database failed.');
        }
    }

    public function drop(string $database): void
    {
        $this->pdo('postgres')->exec('DROP DATABASE IF EXISTS '.$this->quote($database).' WITH (FORCE)');
    }

    /** @return string[] */
    private function connectionArgs(): array
    {
        $c = config('database.connections.central');

        return ['-h', (string) $c['host'], '-p', (string) $c['port'], '-U', (string) $c['username']];
    }

    private function run(array $command, string $label): void
    {
        $c = config('database.connections.central');
        $process = new Process($command, null, ['PGPASSWORD' => (string) $c['password']], null, (float) config('backup.timeout_seconds'));

        try {
            $process->run();
        } catch (\Throwable $e) {
            throw new BackupException("{$label} could not run: ".class_basename($e));
        }

        if (! $process->isSuccessful()) {
            throw new BackupException("{$label} failed: ".$this->firstLine($process->getErrorOutput()));
        }
    }

    private function firstLine(string $stderr): string
    {
        $line = trim(strtok(trim($stderr), "\n") ?: 'no error output');

        return mb_substr($line, 0, 300);
    }

    private function pdo(string $database): PDO
    {
        $c = config('database.connections.central');

        try {
            return new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$database}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            throw new BackupException('Could not connect to the database server.');
        }
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
