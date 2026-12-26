<?php

namespace App\Domain\Platform\Models;

use App\Domain\Platform\Audit\AuditRedactor;
use App\Domain\Platform\Audit\OperatorContext;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class PlatformAuditEvent extends Model
{
    use CentralConnection;

    public const UPDATED_AT = null;

    protected $fillable = ['event', 'actor_type', 'actor_id', 'tenant_id', 'context', 'ip_address'];

    protected $casts = [
        'context' => 'array',
    ];

    /**
     * The log is append-only (P6-05): the model refuses to change or delete a row, and a trigger in the
     * database refuses the same for queries that bypass the model (see the migration).
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Platform audit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Platform audit events are append-only.'));
    }

    /**
     * Record one event. Secrets in $context are redacted. When an operator command is running, `system`/`cli`
     * actors are replaced by that operator (OperatorContext), so work done through services is attributed too;
     * a plain `cli` actor without an id gets `user@host`. Web actors (`platform_user`, `guest`) are kept as given.
     */
    public static function record(string $event, ?string $tenantId = null, array $context = [], ?string $actorType = 'system', ?string $actorId = null): self
    {
        if (in_array($actorType, ['system', 'cli'], true) && ($operator = app(OperatorContext::class)->actor())) {
            [$actorType, $actorId] = [$operator['type'], $operator['id']];
        } elseif ($actorType === 'cli' && $actorId === null) {
            $actorId = OperatorContext::osIdentity();
        }

        return static::create([
            'event' => $event,
            'tenant_id' => $tenantId,
            'context' => AuditRedactor::redact($context),
            'actor_type' => $actorType,
            'actor_id' => $actorId !== null ? mb_substr($actorId, 0, 64) : null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
