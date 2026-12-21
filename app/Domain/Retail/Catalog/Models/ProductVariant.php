<?php

namespace App\Domain\Retail\Catalog\Models;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sellable combination of a product's attributes (P5-01, ADR-0001). Once a product has
 * at least one variant, the product's own price/stock stop being used for selling; everything
 * goes through the variant (sku, barcode, buy/sell price, stock) instead, same as Product's
 * own outlet-scoped figures (ADR-0004).
 */
class ProductVariant extends Model
{
    use HasFactory;

    protected $table = 'retail_product_variants';

    protected static function booted(): void
    {
        static::created(function (ProductVariant $variant) {
            $outletId = app(CurrentOutlet::class)->idOrDefault();

            if ($outletId !== null) {
                $variant->outletSettings()->create([
                    'outlet_id' => $outletId,
                    'stock' => (int) $variant->stock,
                ]);
            }
        });
    }

    protected $fillable = [
        'product_id',
        'sku',
        'barcode',
        'buy_price',
        'sell_price',
        'stock',
        'is_active',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'buy_price' => 'integer',
        'sell_price' => 'integer',
        'stock' => 'integer',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductVariantValue::class);
    }

    public function outletSettings(): HasMany
    {
        return $this->hasMany(ProductVariantOutletSetting::class);
    }

    public function stockMutations(): HasMany
    {
        return $this->hasMany(ProductVariantStockMutation::class);
    }

    /** Stock at $outletId; the tenant-wide total when $outletId is null. */
    public function stockAt(?int $outletId): int
    {
        if ($outletId === null) {
            return (int) $this->stock;
        }

        return (int) $this->outletSettings()->where('outlet_id', $outletId)->value('stock');
    }

    /** Selling price at $outletId: the outlet override when set, otherwise the base price. */
    public function priceAt(?int $outletId): int
    {
        if ($outletId === null) {
            return (int) $this->sell_price;
        }

        return (int) ($this->outletSettings()->where('outlet_id', $outletId)->value('sell_price') ?? $this->sell_price);
    }

    public function isAvailableAt(?int $outletId): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $outletId === null
            || $this->outletSettings()->where('outlet_id', $outletId)->where('available', false)->doesntExist();
    }

    /** "Merah / L" — the variant's attribute values, in a stable order, for receipts and the POS. */
    public function label(): string
    {
        return $this->values->sortBy('product_attribute_id')->pluck('value')->implode(' / ');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
