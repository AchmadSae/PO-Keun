<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Audit\IdentifiesOperator;
use App\Domain\Platform\Provisioning\ProvisioningException;
use App\Domain\Platform\Provisioning\ProvisioningRequest;
use App\Domain\Platform\Provisioning\TenantProvisioner;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan tenant:create <slug> "<Business Name>" [--plan=] [--admin-email=] [--domain=] [--profile=] [--sample]
 * php artisan tenant:create --resume <slug>
 *
 * PRD §12.1. The admin one-time password is printed once to the terminal and never logged.
 */
class TenantCreate extends Command
{
    use IdentifiesOperator;

    protected $signature = 'tenant:create
        {slug? : Immutable tenant slug, ^[a-z][a-z0-9-]{2,29}$}
        {name? : Business name}
        {--plan= : Plan code (e.g. starter)}
        {--admin-email= : Email of the first tenant admin}
        {--admin-name=Owner : Name of the first tenant admin}
        {--domain= : Full domain (default <slug>.TENANT_BASE_DOMAIN)}
        {--profile=fnb : Default business profile: fnb | retail_store}
        {--sample : Seed demo/sample data (development only)}
        {--resume= : Resume a failed provisioning run for this slug}
        {--operator= : Email of the platform operator running this (audit log); default: your user@host}';

    protected $description = 'Provision a tenant: central record, domain, database pos_t_<slug>, migrations, baseline seed and admin (idempotent, resumable)';

    public function handle(TenantProvisioner $provisioner): int
    {
        if (! $this->identifyOperator()) {
            return self::FAILURE;
        }

        $provisioner->reporter = function (string $step, string $state) {
            if ($state === 'done') {
                $this->components->task($step);
            }
        };

        try {
            if ($slug = $this->option('resume')) {
                $this->components->info("Resuming provisioning for '{$slug}'");
                $this->audit('tenant.provisioning_started', $slug, ['resume' => true]);
                $result = $provisioner->resume($slug);
            } else {
                $slug = (string) $this->argument('slug');
                $name = (string) $this->argument('name');

                if ($slug === '' || $name === '') {
                    $this->components->error('Usage: tenant:create <slug> "<Business Name>" --admin-email=<email> [options]');

                    return self::INVALID;
                }

                $this->audit('tenant.provisioning_started', $slug, [
                    'resume' => false,
                    'plan' => $this->option('plan') ?: null,
                    'business_profile' => (string) $this->option('profile'),
                    'sample_data' => (bool) $this->option('sample'),
                ]);
                $result = $provisioner->provision(new ProvisioningRequest(
                    slug: $slug,
                    name: $name,
                    adminEmail: (string) ($this->option('admin-email') ?: "admin@{$slug}.test"),
                    adminName: (string) $this->option('admin-name'),
                    plan: $this->option('plan') ?: null,
                    domain: $this->option('domain') ?: null,
                    businessProfile: (string) $this->option('profile'),
                    withSampleData: (bool) $this->option('sample'),
                ));
            }
        } catch (ProvisioningException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->components->error("Provisioning gagal pada langkah '{$provisioner->failedStep}': ".$e->getMessage());
            $this->line('Perbaiki penyebabnya lalu jalankan: php artisan tenant:create --resume '.($this->option('resume') ?: $this->argument('slug')));
            $this->showIssuedPassword($provisioner->issuedAdminPassword());

            return self::FAILURE;
        }

        $this->newLine();
        $this->components->info("Tenant '{$result->tenant->id}' aktif.");
        $this->components->twoColumnDetail('Domain', $result->domain);
        $this->components->twoColumnDetail('Database', $result->tenant->database()->getName());
        $this->components->twoColumnDetail('Admin', $result->adminEmail);

        if ($result->adminPassword) {
            $this->showIssuedPassword($result->adminPassword);
        } else {
            $this->line('  Admin sudah ada dari percobaan sebelumnya; password tidak diterbitkan ulang.');
            $this->line('  Jika hilang: php artisan tenant:reset-admin-password '.$result->tenant->id.' '.$result->adminEmail);
        }

        return self::SUCCESS;
    }

    private function showIssuedPassword(?string $password): void
    {
        if (! $password) {
            return;
        }

        $this->components->warn('Password sementara admin (hanya ditampilkan sekali, wajib diganti saat login):');
        $this->line('  '.$password);
    }
}
