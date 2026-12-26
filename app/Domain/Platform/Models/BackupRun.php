<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class BackupRun extends Model
{
    use CentralConnection;

    public const SCOPE_CENTRAL = 'central';

    public const SCOPE_TENANT = 'tenant';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'scope', 'tenant_id', 'database', 'status', 'path', 'files_path', 'size_bytes', 'checksum',
        'error_summary', 'started_at', 'finished_at', 'verified_at', 'verified_note', 'pruned_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'verified_at' => 'datetime',
        'pruned_at' => 'datetime',
    ];
}
