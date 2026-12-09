<?php

namespace App\Domain\Platform\Provisioning;

use App\Domain\Platform\Models\ProvisioningRun;
use App\Domain\Platform\Models\Tenant;

final class ProvisioningResult
{
    /**
     * @param  string|null  $adminPassword  one-time password, only set when the admin was created in this run.
     *                                      Callers must show it once and never log it.
     */
    public function __construct(
        public readonly Tenant $tenant,
        public readonly ProvisioningRun $run,
        public readonly string $domain,
        public readonly string $adminEmail,
        public readonly ?string $adminPassword,
        public readonly array $completedSteps,
    ) {}
}
