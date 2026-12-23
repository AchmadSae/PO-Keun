<?php

namespace App\Domain\Core\Sales\Models;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerCredit;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    use BelongsToOutlet, HasFactory;

    protected $fillable = [
        'outlet_id',
        'code',
        'transaction_id',
        'customer_id',
        'cashier_id',
        'cashier_shift_id',
        'status',
        'return_type',
        'refund_amount',
        'credited_amount',
        'total_return_amount',
        'total_exchange_amount',
        'extra_payment_amount',
        'notes',
        'completed_at',
    ];

    protected $casts = [
        'transaction_id' => 'integer',
        'customer_id' => 'integer',
        'cashier_id' => 'integer',
        'cashier_shift_id' => 'integer',
        'refund_amount' => 'integer',
        'credited_amount' => 'integer',
        'total_return_amount' => 'integer',
        'total_exchange_amount' => 'integer',
        'extra_payment_amount' => 'integer',
        'completed_at' => 'datetime',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function cashierShift()
    {
        return $this->belongsTo(CashierShift::class);
    }

    public function items()
    {
        return $this->hasMany(SalesReturnItem::class);
    }

    public function exchangeItems()
    {
        return $this->hasMany(SalesReturnExchangeItem::class);
    }

    public function customerCredits()
    {
        return $this->hasMany(CustomerCredit::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
