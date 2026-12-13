<?php

namespace App\Domain\Core\Outlet\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every change of an outlet's business profile override (ADR-0004: history is kept). */
class OutletProfileHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'outlet_id',
        'from_profile',
        'to_profile',
        'changed_by',
        'changed_at',
    ];

    protected $casts = [
        'outlet_id' => 'integer',
        'changed_by' => 'integer',
        'changed_at' => 'datetime',
    ];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
