<?php

namespace App\Domain\Core\Outlet\Services;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Shared\Outlet\CurrentOutlet;

/**
 * Holds the outlet of the current request. Set by ResolveCurrentOutlet; reset whenever
 * tenancy starts or ends (TenancyServiceProvider), so it never leaks across tenants.
 */
class OutletContext implements CurrentOutlet
{
    private ?int $outletId = null;

    private ?Outlet $outlet = null;

    private ?int $defaultId = null;

    public function id(): ?int
    {
        return $this->outletId;
    }

    public function idOrDefault(): ?int
    {
        return $this->outletId ?? ($this->defaultId ??= Outlet::query()->where('is_default', true)->value('id'));
    }

    public function businessProfile(): ?string
    {
        return $this->outlet()?->business_profile;
    }

    public function set(?int $outletId): void
    {
        if ($outletId !== $this->outletId) {
            $this->outlet = null;
        }

        $this->outletId = $outletId;
    }

    public function forget(): void
    {
        $this->outletId = null;
        $this->outlet = null;
        $this->defaultId = null;
    }

    public function outlet(): ?Outlet
    {
        if ($this->outletId === null) {
            return null;
        }

        return $this->outlet ??= Outlet::query()->find($this->outletId);
    }
}
