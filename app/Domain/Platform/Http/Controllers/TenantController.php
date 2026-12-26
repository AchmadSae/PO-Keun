<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Models\ProvisioningRun;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Ops\OpsHealth;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only tenant overview for platform operators. Reads central metadata only —
 * never opens a tenant database (ADR-0002 rule 6).
 */
class TenantController extends Controller
{
    public function index(OpsHealth $health): Response
    {
        $backups = $health->backupStatuses();

        $latestRuns = ProvisioningRun::query()
            ->whereIn('id', ProvisioningRun::query()->selectRaw('max(id)')->groupBy('tenant_id'))
            ->get()
            ->keyBy('tenant_id');

        $tenants = Tenant::query()
            ->with('domains')
            ->orderBy('id')
            ->get()
            ->map(fn (Tenant $tenant) => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status,
                'tier' => $tenant->tier,
                'business_profile' => $tenant->business_profile,
                'domains' => $tenant->domains->pluck('domain'),
                'backup' => $backups[$tenant->id] ?? null,
                'created_at' => optional($tenant->created_at)->toDateTimeString(),
                'provisioning' => optional($latestRuns->get($tenant->id), fn (ProvisioningRun $run) => [
                    'status' => $run->status,
                    'last_step' => $run->last_step,
                    'error_code' => $run->error_code,
                ]),
            ]);

        // Runs that failed before the tenant row existed.
        $orphanRuns = $latestRuns
            ->reject(fn (ProvisioningRun $run, string $tenantId) => $tenants->contains('id', $tenantId))
            ->values()
            ->map(fn (ProvisioningRun $run) => $run->only(['tenant_id', 'status', 'last_step', 'error_code']));

        return Inertia::render('Platform/Tenants', [
            'tenants' => $tenants,
            // P6-04: health checks and the central backup, read from central metadata only.
            'health' => $health->checks(),
            'centralBackup' => $backups['central'],
            'orphanRuns' => $orphanRuns,
        ]);
    }
}
