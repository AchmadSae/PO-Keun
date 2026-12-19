<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Core\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;

/**
 * A named group of add-on choices for a product ("Level Gula", "Topping"), with how many
 * of its modifiers may, or must, be picked (P4-02).
 */
class ModifierGroup extends Model
{
    protected $fillable = ['name', 'min_select', 'max_select', 'is_required'];

    protected $casts = [
        'min_select' => 'integer',
        'max_select' => 'integer',
        'is_required' => 'boolean',
    ];

    public function modifiers()
    {
        return $this->hasMany(Modifier::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_modifier_groups')
            ->withPivot('sort_order')
            ->withTimestamps();
    }
}
