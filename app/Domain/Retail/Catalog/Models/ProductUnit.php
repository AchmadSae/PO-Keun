<?php

namespace App\Domain\Retail\Catalog\Models;

use App\Domain\Core\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An optional alternate selling unit of a product (P5-02), e.g. "Dus" = 12 "Pcs". Carries its
 * own name, conversion factor (how many base units) and sell price; the product's own stock
 * (ADR-0004) is still the single source of truth, in base units.
 */
class ProductUnit extends Model
{
    protected $table = 'retail_product_units';

    protected $fillable = [
        'product_id',
        'name',
        'conversion_factor',
        'sell_price',
        'barcode',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'conversion_factor' => 'integer',
        'sell_price' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
