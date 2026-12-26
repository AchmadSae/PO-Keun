<?php

namespace App\Domain\Platform\Backup;

/**
 * The PostgreSQL client tools behind backups (P6-04). A contract so tests can run the whole
 * pipeline without a pg_dump whose major version matches the server.
 */
interface DatabaseDumper
{
    /** Dump $database to $file in custom format (-Fc). @throws BackupException */
    public function dump(string $database, string $file): void;

    /** Make sure $file is a readable archive (pg_restore --list). @throws BackupException */
    public function verifyArchive(string $file): void;

    /** Create the new database $database and restore $file into it. @throws BackupException */
    public function restoreIntoNew(string $file, string $database): void;

    /** First column of the first row of $sql, run on $database. @throws BackupException */
    public function scalar(string $database, string $sql): string;

    /** Drop $database if it exists. */
    public function drop(string $database): void;
}
