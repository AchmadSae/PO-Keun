<?php

namespace App\Domain\Core\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product at one outlet (ADR-0004): its stock there, an optional price override and
 * whether it is sold there. Stock is changed only through Inventory's StockMutationService,
 * which also keeps products.stock (the tenant-wide total) and the stock ledger in step.
 */
class ProductOutletSetting extends Model
{
    protected $fillable = [
        'product_id',
        'outlet_id',
        'stock',
        'sell_price',
        'available',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'outlet_id' => 'integer',
        'stock' => 'integer',
        'sell_price' => 'integer',
        'available' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
