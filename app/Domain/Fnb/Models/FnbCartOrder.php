<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Model;

/** Order type and table of a cashier's cart (P7-07.2). `hold_id` is '' for the active cart. */
class FnbCartOrder extends Model
{
    use BelongsToOutlet;

    public const ACTIVE = '';

    protected $fillable = ['cashier_id', 'outlet_id', 'hold_id', 'order_type', 'table_id'];

    public function table()
    {
        return $this->belongsTo(Table::class);
    }
}
