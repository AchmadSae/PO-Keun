<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class BillingWebhookEvent extends Model
{
    use CentralConnection;

    public const OUTCOME_APPLIED = 'applied';

    public const OUTCOME_ALREADY_PAID = 'already_paid';

    public const OUTCOME_IGNORED = 'ignored';

    public const OUTCOME_INVOICE_NOT_FOUND = 'invoice_not_found';

    public const OUTCOME_AMOUNT_MISMATCH = 'amount_mismatch';

    public const OUTCOME_INVOICE_NOT_PAYABLE = 'invoice_not_payable';

    public const OUTCOME_REFERENCE_CONFLICT = 'reference_conflict';

    /** Outcomes that mean money or state needs a human (reported by subscriptions:reconcile). */
    public const PROBLEM_OUTCOMES = [
        self::OUTCOME_INVOICE_NOT_FOUND,
        self::OUTCOME_AMOUNT_MISMATCH,
        self::OUTCOME_INVOICE_NOT_PAYABLE,
        self::OUTCOME_REFERENCE_CONFLICT,
    ];

    protected $fillable = [
        'provider', 'event_id', 'invoice_number', 'subscription_invoice_id', 'provider_status',
        'normalized_status', 'amount', 'outcome', 'received_count', 'payload', 'received_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'received_count' => 'integer',
        'payload' => 'array',
        'received_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'subscription_invoice_id');
    }
}
