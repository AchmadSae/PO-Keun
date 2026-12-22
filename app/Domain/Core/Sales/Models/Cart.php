<?php

namespace App\Domain\Core\Sales\Models;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    use BelongsToOutlet, HasFactory;

    /**
     * fillable
     *
     * @var array
     */
    protected $fillable = [
        'outlet_id',
        'cashier_id', 'product_id', 'product_variant_id', 'product_unit_id', 'qty', 'price', 'hold_id', 'hold_label', 'held_at',
    ];

    /**
     * casts
     *
     * @var array
     */
    protected $casts = [
        'held_at' => 'datetime',
    ];

    /**
     * product
     *
     * @return void
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Scope for active (not held) carts
     */
    public function scopeActive($query)
    {
        return $query->whereNull('hold_id');
    }

    /**
     * Scope for held carts
     */
    public function scopeHeld($query)
    {
        return $query->whereNotNull('hold_id');
    }

    /**
     * Scope for specific hold group
     */
    public function scopeForHold($query, $holdId)
    {
        return $query->where('hold_id', $holdId);
    }
}
