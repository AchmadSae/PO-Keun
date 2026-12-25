<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class SubscriptionInvoice extends Model
{
    use CentralConnection;

    public const STATUS_OPEN = 'open';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'subscription_id', 'tenant_id', 'number', 'amount', 'currency', 'status',
        'provider_ref', 'due_at', 'paid_at', 'plan_snapshot',
    ];

    protected $casts = [
        'amount' => 'integer',
        'due_at' => 'datetime',
        'paid_at' => 'datetime',
        'plan_snapshot' => 'array',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
