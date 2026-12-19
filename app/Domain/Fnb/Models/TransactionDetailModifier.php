<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Core\Sales\Models\TransactionDetail;
use Illuminate\Database\Eloquent\Model;

/**
 * Snapshot of a modifier chosen on an order line (ADR-0005, P4-02): copied when the line is
 * created, so editing or deleting the modifier afterwards never changes a past order.
 */
class TransactionDetailModifier extends Model
{
    protected $fillable = [
        'transaction_detail_id',
        'modifier_group_id',
        'modifier_id',
        'group_name',
        'modifier_name',
        'price_delta',
        'qty',
    ];

    protected $casts = [
        'price_delta' => 'integer',
        'qty' => 'integer',
    ];

    public function transactionDetail()
    {
        return $this->belongsTo(TransactionDetail::class);
    }

    public function modifierGroup()
    {
        return $this->belongsTo(ModifierGroup::class);
    }

    public function modifier()
    {
        return $this->belongsTo(Modifier::class);
    }
}
