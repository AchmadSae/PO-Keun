<?php

namespace App\Domain\Core\Customer\Models;

use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerVoucher extends Model
{
    use HasFactory;

    public const TYPE_FIXED_AMOUNT = 'fixed_amount';

    public const TYPE_PERCENTAGE = 'percentage';

    protected $fillable = [
        'customer_id',
        'code',
        'name',
        'discount_type',
        'discount_value',
        'minimum_order',
        'is_active',
        'is_used',
        'starts_at',
        'expires_at',
        'used_at',
        'used_transaction_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'customer_id' => 'integer',
        'discount_value' => 'float',
        'minimum_order' => 'integer',
        'is_active' => 'boolean',
        'is_used' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'used_transaction_id' => 'integer',
        'created_by' => 'integer',
    ];

    /** List filters of the dashboard and /api/v1; empty ones are ignored. */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($match) => $match
                ->where('code', 'ilike', "%{$search}%")
                ->orWhere('name', 'ilike', "%{$search}%")
                ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'ilike', "%{$search}%"))))
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                'active' => $q->where('is_active', true)->where('is_used', false),
                'scheduled' => $q->where('is_active', true)->where('is_used', false)->where('starts_at', '>', now()),
                'expired' => $q->where('expires_at', '<', now()),
                'used' => $q->where('is_used', true),
                'inactive' => $q->where('is_active', false),
                default => $q,
            });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function usedTransaction()
    {
        return $this->belongsTo(Transaction::class, 'used_transaction_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currentStatusLabel(): string
    {
        if ($this->is_used) {
            return 'used';
        }

        if (! $this->is_active) {
            return 'inactive';
        }

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }
}
