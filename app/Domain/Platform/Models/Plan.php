<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class Plan extends Model
{
    use CentralConnection;

    protected $fillable = ['code', 'name', 'price', 'interval', 'features', 'limits', 'supported_verticals', 'active'];

    protected $casts = [
        'price' => 'integer',
        'features' => 'array',
        'limits' => 'array',
        'supported_verticals' => 'array',
        'active' => 'boolean',
    ];

    public function capabilities(): BelongsToMany
    {
        return $this->belongsToMany(Capability::class, 'plan_capabilities')->withPivot('limit_override');
    }
}
