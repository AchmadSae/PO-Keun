<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Model;

/**
 * An order in the F&B queue (ADR-0005): a separate record pointing at the transaction,
 * numbered per outlet per day. Kitchen and queue screens are Phase 4.
 */
class FnbOrderQueue extends Model
{
    use BelongsToOutlet;

    public const STATUSES = ['queued', 'preparing', 'ready', 'served', 'cancelled'];

    protected $fillable = [
        'transaction_id', 'outlet_id', 'queue_date', 'queue_number', 'status', 'pickup_at',
    ];

    protected $casts = [
        'queue_date' => 'date',
        'queue_number' => 'integer',
        'pickup_at' => 'datetime',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
