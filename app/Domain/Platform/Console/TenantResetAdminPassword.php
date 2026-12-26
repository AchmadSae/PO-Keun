<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Audit\IdentifiesOperator;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Issue a new one-time password for a tenant user (operator recovery). Printed once, never logged. */
class TenantResetAdminPassword extends Command
{
    use IdentifiesOperator;

    protected $signature = 'tenant:reset-admin-password {tenant : Tenant slug} {email : Tenant user email} {--operator= : Email of the platform operator running this (audit log); default: your user@host}';

    protected $description = 'Issue a new one-time password (must be changed on login) for a user inside a tenant';

    public function handle(): int
    {
        if (! $this->identifyOperator()) {
            return self::FAILURE;
        }

        $tenant = Tenant::find($this->argument('tenant'));

        if (! $tenant) {
            $this->components->error('Tenant tidak ditemukan.');

            return self::FAILURE;
        }

        $password = Str::password(16);

        $found = $tenant->run(function () use ($password) {
            $user = User::where('email', $this->argument('email'))->first();

            if (! $user) {
                return false;
            }

            $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

            return true;
        });

        if (! $found) {
            $this->components->error('User tidak ditemukan di tenant ini.');

            return self::FAILURE;
        }

        PlatformAuditEvent::record('tenant.admin_password_reset', $tenant->id, ['email' => $this->argument('email')], 'cli');

        $this->components->warn('Password sementara (hanya ditampilkan sekali, wajib diganti saat login):');
        $this->line('  '.$password);

        return self::SUCCESS;
    }
}
