<?php

namespace App\Domain\Platform\Provisioning;

/** Input for TenantProvisioner. Never carries secrets. */
final class ProvisioningRequest
{
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $adminEmail,
        public readonly string $adminName = 'Owner',
        public readonly ?string $plan = null,
        public readonly ?string $domain = null,
        public readonly string $businessProfile = 'fnb',
        public readonly bool $withSampleData = false,
    ) {}

    public static function fromOptions(string $slug, array $options): self
    {
        return new self(
            slug: $slug,
            name: (string) $options['name'],
            adminEmail: (string) $options['admin_email'],
            adminName: (string) ($options['admin_name'] ?? 'Owner'),
            plan: $options['plan'] ?? null,
            domain: $options['domain'] ?? null,
            businessProfile: (string) ($options['business_profile'] ?? 'fnb'),
            withSampleData: (bool) ($options['sample'] ?? false),
        );
    }

    /** Persisted in provisioning_runs.options so a run can be resumed. */
    public function toOptions(): array
    {
        return [
            'name' => $this->name,
            'admin_email' => $this->adminEmail,
            'admin_name' => $this->adminName,
            'plan' => $this->plan,
            'domain' => $this->domain,
            'business_profile' => $this->businessProfile,
            'sample' => $this->withSampleData,
        ];
    }
}
