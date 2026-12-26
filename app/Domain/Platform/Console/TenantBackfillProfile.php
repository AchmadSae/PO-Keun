<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Audit\IdentifiesOperator;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * One-off for tenants provisioned before P3-01: write the tenant DB profile row from the
 * central copy (tenants.business_profile, default fnb) and give tenants without a
 * subscription a trialing one on the starter plan. Safe to run again.
 *
 * Run `tenants:migrate` first so tenant_profiles exists.
 */
class TenantBackfillProfile extends Command
{
    use IdentifiesOperator;

    protected $signature = 'tenant:backfill-profile
        {--tenants=* : Only these tenant slugs}
        {--profile=fnb : Profile for tenants that have none recorded}
        {--operator= : Email of the platform operator running this (audit log); default: your user@host}';

    protected $description = 'Write the business profile row and a starter subscription for tenants created before P3-01';

    public function handle(TenantProfileAssigner $assigner): int
    {
        if (! $this->identifyOperator()) {
            return self::FAILURE;
        }

        $failures = 0;
        $done = [];

        $query = Tenant::query()->orderBy('id');
        if ($only = $this->option('tenants')) {
            $query->whereIn('id', $only);
        }

        $query->each(function (Tenant $tenant) use ($assigner, &$failures, &$done) {
            try {
                $profile = $tenant->business_profile ?: (string) $this->option('profile');
                $assigner->assign($tenant, $profile);
                $subscription = $assigner->ensureSubscription($tenant);

                $done[] = $tenant->id;
                $this->line("[{$tenant->id}] profile={$profile} subscription={$subscription->status}");
            } catch (Throwable $e) {
                $failures++;
                report($e);
                $this->error("[{$tenant->id}] failed: ".$e->getMessage());
            }
        });

        $this->audit('tenant.profile_backfilled', null, ['tenants' => $done, 'failed' => $failures]);

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
