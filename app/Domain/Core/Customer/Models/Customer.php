<?php

namespace App\Domain\Core\Customer\Models;

use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    /**
     * fillable
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'no_telp',
        'address',
        'is_loyalty_member',
        'member_code',
        'loyalty_tier',
        'loyalty_points',
        'loyalty_total_spent',
        'loyalty_transaction_count',
        'loyalty_member_since',
        'last_purchase_at',
        'province_id',
        'province_name',
        'regency_id',
        'regency_name',
        'district_id',
        'district_name',
        'village_id',
        'village_name',
    ];

    protected $casts = [
        'is_loyalty_member' => 'boolean',
        'loyalty_points' => 'integer',
        'loyalty_total_spent' => 'integer',
        'loyalty_transaction_count' => 'integer',
        'loyalty_member_since' => 'datetime',
        'last_purchase_at' => 'datetime',
    ];

    /** By name, member code or phone number. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        // `ilike`: laravolt/indonesia replaces whereLike() with a case-sensitive one.
        return $term === null || $term === '' ? $query : $query->where(fn (Builder $match) => $match
            ->where('name', 'ilike', "%{$term}%")
            ->orWhere('member_code', 'ilike', "%{$term}%")
            ->orWhereRaw('no_telp::text like ?', ["%{$term}%"]));
    }

    /** Everyone who is or was a member; $status is `active`, `inactive` or null for both. */
    public function scopeMembers(Builder $query, ?string $status = null, ?string $tier = null): Builder
    {
        return $query
            ->where(fn (Builder $either) => $either->where('is_loyalty_member', true)->orWhereNotNull('member_code'))
            ->when($status === 'active', fn ($q) => $q->where('is_loyalty_member', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_loyalty_member', false))
            ->when($tier, fn ($q) => $q->where('loyalty_tier', $tier));
    }

    public function salesReturns()
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function customerCredits()
    {
        return $this->hasMany(CustomerCredit::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function loyaltyPointHistories()
    {
        return $this->hasMany(LoyaltyPointHistory::class);
    }

    public function vouchers()
    {
        return $this->hasMany(CustomerVoucher::class);
    }

    public function receivables()
    {
        return $this->hasMany(Receivable::class);
    }

    public function segmentMemberships()
    {
        return $this->hasMany(CustomerSegmentMembership::class);
    }

    public function segments()
    {
        return $this->belongsToMany(CustomerSegment::class, 'customer_segment_memberships')
            ->withPivot(['source', 'matched_at'])
            ->withTimestamps();
    }
}
