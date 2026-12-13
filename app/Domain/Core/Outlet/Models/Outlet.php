<?php

namespace App\Domain\Core\Outlet\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A physical outlet of the tenant (ADR-0004). Stock, shifts and transactions belong to one
 * outlet; business_profile overrides the tenant default for this outlet only.
 */
class Outlet extends Model
{
    protected $fillable = [
        'code',
        'name',
        'address',
        'phone',
        'business_profile',
        'is_default',
        'active',
    ];

    protected $casts = [
        'id' => 'integer',
        'is_default' => 'boolean',
        'active' => 'boolean',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'outlet_user')->withTimestamps();
    }

    public function profileHistories(): HasMany
    {
        return $this->hasMany(OutletProfileHistory::class)->latest('changed_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }
}
