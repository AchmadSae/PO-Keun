<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Model;

/** The note of a sold line, for the kitchen (P7-07.2). */
class FnbTransactionDetailNote extends Model
{
    protected $fillable = ['transaction_detail_id', 'note'];
}
