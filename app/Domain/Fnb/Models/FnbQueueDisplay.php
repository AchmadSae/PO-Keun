<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An outlet's public queue display screen (P4-04), identified by an opaque token (never
 * the outlet id) so one tenant's screens cannot be pointed at by guessing. Looked up by
 * token before the outlet is known, so it carries no outlet scope of its own.
 */
class FnbQueueDisplay extends Model
{
    protected $fillable = ['outlet_id', 'token'];
}
