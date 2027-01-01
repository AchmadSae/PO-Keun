<?php

namespace App\Domain\Core\Purchasing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payable extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'document_number',
        'total',
        'paid',
        'due_date',
        'status',
        'note',
        'purchase_order_id',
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

    /** List filters of the dashboard and /api/v1; empty ones are ignored. */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->whereStatusNow($value))
            ->when($filters['supplier'] ?? null, fn ($q, $value) => $q->where('supplier_id', $value))
            ->when($filters['invoice'] ?? null, fn ($q, $value) => $q->where('document_number', 'ilike', "%{$value}%"))
            ->when($filters['due_from'] ?? null, fn ($q, $value) => $q->whereDate('due_date', '>=', $value))
            ->when($filters['due_to'] ?? null, fn ($q, $value) => $q->whereDate('due_date', '<=', $value));
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function payments()
    {
        return $this->hasMany(PayablePayment::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** The status that follows from the amounts and the due date; the stored one is only updated by a change. */
    public function statusNow(): string
    {
        return match (true) {
            $this->remaining <= 0 => 'paid',
            $this->due_date !== null && now()->gt($this->due_date) => 'overdue',
            $this->paid > 0 => 'partial',
            default => 'unpaid',
        };
    }

    /** Filters on the status as shown, in which an unpaid debt becomes overdue by itself. */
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
}
