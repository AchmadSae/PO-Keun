<?php

namespace App\Domain\Retail\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The variant stock ledger (P5-01), Retail's own, mirroring Core\Inventory\StockMutation. */
class ProductVariantStockMutation extends Model
{
    protected $table = 'retail_product_variant_stock_mutations';

    protected $fillable = [
        'outlet_id',
        'product_variant_id',
        'reference_type',
        'reference_id',
        'mutation_type',
        'qty',
        'stock_before',
        'stock_after',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'outlet_id' => 'integer',
        'product_variant_id' => 'integer',
        'reference_id' => 'integer',
        'qty' => 'integer',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
        'created_by' => 'integer',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
