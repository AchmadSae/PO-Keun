<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Database\Eloquent\Model;

/**
 * F&B facts of a transaction (ADR-0005): the table and session it was ordered from.
 * `display` is a frozen copy for receipts and screens; never query or join on it.
 */
class FnbTransactionSnapshot extends Model
{
    protected $fillable = [
        'transaction_id', 'outlet_id', 'table_id', 'table_session_id', 'table_name', 'display',
    ];

    protected $casts = [
        'display' => 'array',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function tableSession()
    {
        return $this->belongsTo(TableSession::class);
    }
}
