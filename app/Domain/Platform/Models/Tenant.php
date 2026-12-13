<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A PO-keun client/business account (ADR-0002). Lives in the central database.
 *
 * The primary key is the immutable slug. Operational data lives in the tenant
 * database pos_t_<slug> (hyphens become underscores) and is never read from here.
 *
 * @property string $id
 * @property string $name
 * @property string $status
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public const STATUS_PROVISIONING = 'provisioning';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ARCHIVED = 'archived';

    /** The slug is the primary key: never auto-increment, never cast to int. */
    public function getIncrementing()
    {
        return false;
    }

    public function getKeyType()
    {
        return 'string';
    }

    /** Real columns; everything else is stored in the `data` json column. */
    public static function getCustomColumns(): array
    {
        // business_profile is a copy of the tenant DB assignment (tenant_profiles) for the platform overview.
        return ['id', 'name', 'status', 'tier', 'business_profile', 'timezone', 'locale', 'created_at', 'updated_at'];
    }

    public static function databaseNameFor(string $slug): string
    {
        return config('tenancy.database.prefix').str_replace('-', '_', $slug);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function primaryDomain(): HasOne
    {
        return $this->hasOne(Domain::class, 'tenant_id')->where('is_primary', true);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'tenant_id');
    }

    public function provisioningRuns(): HasMany
    {
        return $this->hasMany(ProvisioningRun::class, 'tenant_id');
    }
}
