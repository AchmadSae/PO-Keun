<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Business profile assignment of the current tenant (ADR-0003/0004). Lives in the TENANT
 * database (default connection once tenancy is initialized), one row per tenant.
 *
 * @property string $default_business_profile
 * @property array $enabled_business_profiles
 * @property array|null $config
 * @property string $profile_version
 */
class TenantProfile extends Model
{
    protected $fillable = ['default_business_profile', 'enabled_business_profiles', 'config', 'profile_version'];

    protected $casts = [
        'enabled_business_profiles' => 'array',
        'config' => 'array',
    ];

    public static function current(): ?self
    {
        return static::query()->orderBy('id')->first();
    }
}
