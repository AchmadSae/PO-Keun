<?php

namespace App\Domain\Retail\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attribute=value pair of a variant (e.g. Warna=Merah), P5-01. */
class ProductVariantValue extends Model
{
    public $timestamps = false;

    protected $table = 'retail_product_variant_values';

    protected $fillable = ['product_variant_id', 'product_attribute_id', 'value'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id');
    }
}
