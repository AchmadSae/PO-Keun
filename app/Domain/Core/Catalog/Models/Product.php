<?php

namespace App\Domain\Core\Catalog\Models;

use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpnameItem;
use App\Domain\Core\Sales\Models\SalesReturnItem;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Support\TenantStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    /**
     * A new product starts with its whole stock in the current outlet (or the default outlet
     * when there is no outlet context, e.g. seeders). StockMutationService::recordInitialStock
     * writes the matching ledger row.
     */
    protected static function booted(): void
    {
        static::created(function (Product $product) {
            $outletId = app(CurrentOutlet::class)->idOrDefault();

            if ($outletId !== null) {
                $product->outletSettings()->create([
                    'outlet_id' => $outletId,
                    'stock' => (int) $product->stock,
                ]);
            }
        });
    }

    protected $casts = [
        'id' => 'integer',
        'category_id' => 'integer',
        'buy_price' => 'integer',
        'sell_price' => 'integer',
        'stock' => 'integer',
        'requires_batch_tracking' => 'boolean',
    ];

    /**
     * fillable
     *
     * @var array
     */
    protected $fillable = [
        'image',
        'barcode',
        'sku',
        'title',
        'description',
        'buy_price',
        'sell_price',
        'category_id',
        'stock',
        'requires_batch_tracking',
    ];

    /**
     * category
     *
     * @return void
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /** Products whose title, SKU or barcode contains $term; every product when it is empty. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $term === null || $term === '' ? $query : $query->where(fn (Builder $match) => $match
            ->whereLike('title', "%{$term}%")
            ->orWhereLike('sku', "%{$term}%")
            ->orWhereLike('barcode', "%{$term}%"));
    }

    public function outletSettings()
    {
        return $this->hasMany(ProductOutletSetting::class);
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
        return $outletId === null
            || $this->outletSettings()->where('outlet_id', $outletId)->where('available', false)->doesntExist();
    }

    /** Products not explicitly disabled at $outletId (every product, tenant-wide, when $outletId is null). */
    public function scopeAvailableAt(Builder $query, ?int $outletId): Builder
    {
        if ($outletId === null) {
            return $query;
        }

        return $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')
            ->from('product_outlet_settings as pos')
            ->whereColumn('pos.product_id', 'products.id')
            ->where('pos.outlet_id', $outletId)
            ->where('pos.available', false));
    }

    /** Adds outlet_stock and outlet_sell_price columns for $outletId (POS product lists). */
    public function scopeWithOutletFigures(Builder $query, ?int $outletId): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        $setting = fn (string $column) => ProductOutletSetting::query()
            ->select($column)
            ->whereColumn('product_id', 'products.id')
            ->where('outlet_id', $outletId)
            ->limit(1);

        return $query->addSelect(['outlet_stock' => $setting('stock'), 'outlet_sell_price' => $setting('sell_price')]);
    }

    /** Products sold and in stock at $outletId (the tenant total when $outletId is null). */
    public function scopeInStockAt(Builder $query, ?int $outletId): Builder
    {
        if ($outletId === null) {
            return $query->where($query->qualifyColumn('stock'), '>', 0);
        }

        return $query->whereExists(fn ($sub) => $sub->selectRaw('1')
            ->from('product_outlet_settings as pos')
            ->whereColumn('pos.product_id', 'products.id')
            ->where('pos.outlet_id', $outletId)
            ->where('pos.available', true)
            ->where('pos.stock', '>', 0));
    }

    /**
     * Products whose stock at $outletId compares to $value (tenant total when $outletId is null).
     * At an outlet only products carried there (a settings row, available) are considered.
     */
    public function scopeWhereStockAt(Builder $query, ?int $outletId, string $operator, int $value): Builder
    {
        if ($outletId === null) {
            return $query->where($query->qualifyColumn('stock'), $operator, $value);
        }

        return $query->whereExists(fn ($sub) => $sub->selectRaw('1')
            ->from('product_outlet_settings as pos')
            ->whereColumn('pos.product_id', 'products.id')
            ->where('pos.outlet_id', $outletId)
            ->where('pos.available', true)
            ->where('pos.stock', $operator, $value));
    }

    public function stockOpnameItems()
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function stockMutations()
    {
        return $this->hasMany(StockMutation::class);
    }

    public function salesReturnItems()
    {
        return $this->hasMany(SalesReturnItem::class);
    }

    public function pricingRules()
    {
        return $this->hasMany(PricingRule::class);
    }

    /**
     * image
     */
    protected function image(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => TenantStorage::url($value, 'products'),
        );
    }
}
