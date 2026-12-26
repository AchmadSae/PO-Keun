<?php

namespace App\Domain\Platform\Backup;

use RuntimeException;

/** A backup, restore or drill step failed. The message is safe to store and show: it never carries secrets. */
class BackupException extends RuntimeException {}
