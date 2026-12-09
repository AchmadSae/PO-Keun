<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class ProvisioningRun extends Model
{
    use CentralConnection;

    public const STATUS_RUNNING = 'running';

    public const STATUS_FAILED = 'failed';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'tenant_id', 'run_key', 'last_step', 'status', 'error_code', 'error_summary',
        'options', 'attempts', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'options' => 'array',
        'attempts' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
