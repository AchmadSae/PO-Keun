<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class PlatformAuditEvent extends Model
{
    use CentralConnection;

    public const UPDATED_AT = null;

    protected $fillable = ['event', 'actor_type', 'actor_id', 'tenant_id', 'context', 'ip_address'];

    protected $casts = [
        'context' => 'array',
    ];

    public static function record(string $event, ?string $tenantId = null, array $context = [], ?string $actorType = 'system', ?string $actorId = null): self
    {
        return static::create([
            'event' => $event,
            'tenant_id' => $tenantId,
            'context' => $context,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
