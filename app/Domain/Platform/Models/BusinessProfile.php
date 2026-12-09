<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class BusinessProfile extends Model
{
    use CentralConnection;

    protected $fillable = ['code', 'name', 'version', 'config_schema', 'active'];

    protected $casts = [
        'config_schema' => 'array',
        'active' => 'boolean',
    ];

    public function capabilities(): BelongsToMany
    {
        return $this->belongsToMany(Capability::class, 'profile_capabilities')->withPivot('default_enabled');
    }
}
