<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Model;

/** Modifiers and note of a cashier's cart line (P7-07.2). `modifiers` keeps the names, in case one is deleted later. */
class FnbCartLine extends Model
{
    protected $fillable = ['cart_id', 'modifiers', 'note'];

    protected $casts = ['modifiers' => 'array'];
}
