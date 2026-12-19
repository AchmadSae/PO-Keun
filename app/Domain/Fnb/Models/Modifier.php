<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Model;

/** A single choice inside a modifier group, with its price difference from the base product (P4-02). */
class Modifier extends Model
{
    protected $fillable = ['modifier_group_id', 'name', 'price_delta', 'is_active'];

    protected $casts = [
        'price_delta' => 'integer',
        'is_active' => 'boolean',
    ];

    public function modifierGroup()
    {
        return $this->belongsTo(ModifierGroup::class);
    }
}
