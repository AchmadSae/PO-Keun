<?php

namespace App\Domain\Core\Customer\Models;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Receivable extends Model
{
    use BelongsToOutlet, HasFactory;

    protected $fillable = [
        'outlet_id',
        'customer_id',
        'transaction_id',
        'invoice',
        'total',
        'paid',
        'due_date',
        'status',
        'note',
        'collection_notes',
    ];

    protected $casts = [
        'total' => 'float',
        'paid' => 'float',
        'due_date' => 'date',
    ];

    protected $appends = [
        'remaining',
        'aging_bucket',
    ];

    /** The status that follows from the amounts and the due date; the stored one is only updated by a payment. */
    public function statusNow(): string
    {
        return match (true) {
            $this->status === 'paid', $this->remaining <= 0 => 'paid',
            $this->due_date !== null && now()->gt($this->due_date) => 'overdue',
            $this->paid > 0 => 'partial',
            default => 'unpaid',
        };
    }

    /** List filters of the dashboard and /api/v1; empty ones are ignored. */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->whereStatusNow($value))
            ->when($filters['customer'] ?? null, fn ($q, $value) => $q->where('customer_id', $value))
            ->when($filters['invoice'] ?? null, fn ($q, $value) => $q->where('invoice', 'ilike', "%{$value}%"))
            ->when($filters['due_from'] ?? null, fn ($q, $value) => $q->whereDate('due_date', '>=', $value))
            ->when($filters['due_to'] ?? null, fn ($q, $value) => $q->whereDate('due_date', '<=', $value));
    }

    /** Filters on the status as shown, in which an unpaid receivable becomes overdue by itself. */
    public function scopeWhereStatusNow(Builder $query, string $status): Builder
    {
        $today = now()->toDateString();

        if ($status === 'paid') {
            return $query->where('status', 'paid');
        }

        $query->where('status', '!=', 'paid');

        return $status === 'overdue'
            ? $query->whereDate('due_date', '<=', $today)
            : $query->where(fn (Builder $due) => $due->whereNull('due_date')->orWhereDate('due_date', '>', $today))
                ->where('paid', $status === 'partial' ? '>' : '<=', 0);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function payments()
    {
        return $this->hasMany(ReceivablePayment::class);
    }

    public function campaignLogs()
    {
        return $this->hasMany(CustomerCampaignLog::class);
    }

    public function getRemainingAttribute(): float
    {
        return max(0, ($this->total ?? 0) - ($this->paid ?? 0));
    }

    public function getAgingBucketAttribute(): string
    {
        if ($this->status === 'paid') {
            return 'paid';
        }

        if (! $this->due_date) {
            return 'no_due_date';
        }

        if (! now()->gt($this->due_date)) {
            return 'current';
        }

        // Signed in Carbon 3: count from the due date, so that overdue is positive.
        $daysOverdue = $this->due_date->diffInDays(now());

        return match (true) {
            $daysOverdue <= 30 => '0-30',
            $daysOverdue <= 60 => '31-60',
            $daysOverdue <= 90 => '61-90',
            default => '90+',
        };
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now());
    }

    public function scopeDueWithinDays($query, int $days = 7)
    {
        return $query->where('status', '!=', 'paid')
            ->whereBetween('due_date', [now()->format('Y-m-d'), now()->addDays($days)->format('Y-m-d')]);
    }

    public function scopeByAgingBucket($query, string $bucket)
    {
        $query->where('status', '!=', 'paid')->whereNotNull('due_date');

        if ($bucket === 'current') {
            $query->whereDate('due_date', '>=', now());
        } else {
            $query->whereDate('due_date', '<', now());

            $daysOverdue = match ($bucket) {
                '0-30' => 30,
                '31-60' => 60,
                '61-90' => 90,
                default => 365,
            };

            $minDays = match ($bucket) {
                '0-30' => 0,
                '31-60' => 31,
                '61-90' => 61,
                default => 91,
            };

            $query->whereBetween('due_date', [
                now()->subDays($daysOverdue)->format('Y-m-d'),
                now()->subDays($minDays)->format('Y-m-d'),
            ]);
        }

        return $query;
    }
}
