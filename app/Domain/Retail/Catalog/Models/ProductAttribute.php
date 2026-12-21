<?php

namespace App\Domain\Retail\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A reusable attribute name (e.g. "Warna", "Ukuran") tenants define for their own variants. */
class ProductAttribute extends Model
{
    protected $table = 'retail_product_attributes';

    protected $fillable = ['name'];

    public function values(): HasMany
    {
        return $this->hasMany(ProductVariantValue::class);
    }
}
