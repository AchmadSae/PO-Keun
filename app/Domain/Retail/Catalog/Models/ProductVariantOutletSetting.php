<?php

namespace App\Domain\Retail\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A variant at one outlet (ADR-0004): its stock there, an optional price override and
 * whether it is sold there. Mirrors Core\Catalog\ProductOutletSetting; stock is changed
 * only through Retail\Catalog\Services\VariantStockService.
 */
class ProductVariantOutletSetting extends Model
{
    protected $table = 'retail_product_variant_outlet_settings';

    protected $fillable = [
        'product_variant_id',
        'outlet_id',
        'stock',
        'sell_price',
        'available',
    ];

    protected $casts = [
        'product_variant_id' => 'integer',
        'outlet_id' => 'integer',
        'stock' => 'integer',
        'sell_price' => 'integer',
        'available' => 'boolean',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
