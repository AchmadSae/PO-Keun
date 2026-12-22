<?php

namespace App\Domain\Core\Sales\Models;

use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TransactionDetail extends Model
{
    use HasFactory;

    /**
     * fillable
     *
     * @var array
     */
    protected $fillable = [
        'transaction_id',
        'product_id',
        'product_variant_id',
        'variant_label',
        'product_unit_id',
        'unit_label',
        'qty',
        'base_unit_price',
        'unit_price',
        'price',
        'discount_total',
        'pricing_rule_id',
        'pricing_rule_name',
        'pricing_rule_kind',
        'pricing_group_key',
        'pricing_group_label',
    ];

    /** ADR-0005: a line keeps the product as it was sold (title, SKU, barcode); receipts read this first. */
    protected static function booted(): void
    {
        static::creating(function (TransactionDetail $detail) {
            if ($detail->product_title !== null || ! $detail->product_id) {
                return;
            }

            $product = Product::query()->find($detail->product_id, ['id', 'title', 'sku', 'barcode']);
            $detail->product_title = $product?->title;
            $detail->product_sku = $product?->sku;
            $detail->product_barcode = $product?->barcode;
        });
    }

    protected $casts = [
        'qty' => 'integer',
        'base_unit_price' => 'integer',
        'unit_price' => 'integer',
        'price' => 'integer',
        'discount_total' => 'integer',
        'pricing_rule_id' => 'integer',
        'pricing_rule_kind' => 'string',
    ];

    /**
     * transaction
     *
     * @return void
     */
    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * product
     *
     * @return void
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function pricingRule()
    {
        return $this->belongsTo(PricingRule::class);
    }

    public function salesReturnItems()
    {
        return $this->hasMany(SalesReturnItem::class);
    }
}
