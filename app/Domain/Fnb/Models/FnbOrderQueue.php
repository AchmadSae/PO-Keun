<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An order in the F&B queue (ADR-0005): a separate record pointing at the transaction,
 * numbered per outlet per day, for QR and cashier orders alike (P7-07.3).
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

    /**
     * Orders the kitchen and the queue screen may show: paid, or sold by the cashier as "bayar nanti"
     * (P7-07.3), and not a pre-order that is still ahead. A transfer or online payment that is not
     * confirmed stays hidden. `origin` matters: an anonymous QR customer can name any payment method.
     */
    public function scopeVisibleToKitchen(Builder $query): void
    {
        $query
            ->where(fn (Builder $query) => $query->whereNull('pickup_at')->orWhere('pickup_at', '<=', now()))
            ->whereHas('transaction', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('payment_status', 'paid')
                    ->orWhere(fn (Builder $query) => $query->where('origin', 'pos')->where('payment_method', 'pay_later'))
            ));
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
