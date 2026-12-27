<?php

/*
 * State the API test collection needs in the tenants `apitest` and `apitest-retail` (P6-13), idempotent.
 * Run by scripts/ci/api-test.sh inside the app: API_TEST_PASSWORD=... php tests/api/prepare.php
 * Only touches those two tenants and the platform operator api-test@platform.test, never in production.
 * With --missing: only prints the tenants that still have to be created. Otherwise prints the queue display
 * token, the only value the collection cannot get over HTTP.
 */

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$password = (string) getenv('API_TEST_PASSWORD');
if (! $app->environment(['local', 'testing']) || strlen($password) < 12) {
    fwrite(STDERR, "prepare.php: needs APP_ENV local/testing and API_TEST_PASSWORD (12+ characters)\n");
    exit(1);
}

if (in_array('--missing', $argv, true)) {
    echo implode(' ', array_diff(['apitest', 'apitest-retail'], Tenant::pluck('id')->all()));
    exit(0);
}

PlatformUser::updateOrCreate(['email' => 'api-test@platform.test'], ['name' => 'API Test', 'password' => $password, 'role' => 'owner', 'status' => 'active']);

foreach (['apitest', 'apitest-retail'] as $slug) {
    $tenant = Tenant::findOrFail($slug);

    // Room for a second outlet and extra users, and a trial that is still running.
    Subscription::where('tenant_id', $slug)->latest('id')->firstOrFail()->update([
        'plan_id' => Plan::where('code', 'growth')->firstOrFail()->id,
        'status' => 'trialing',
        'trial_ends_at' => now()->addDays(14),
    ]);

    $token = $tenant->run(function () use ($slug, $password) {
        User::whereIn('email', ['arya@gmail.com', 'cashier@gmail.com'])->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        User::where('email', "owner@{$slug}.test")->firstOrFail()
            ->forceFill(['password' => $password, 'must_change_password' => false, 'email_verified_at' => now()])->save();

        // Deletes its own account during the run.
        User::firstOrNew(['email' => 'disposable@apitest.test'])
            ->forceFill(['name' => 'Sekali Pakai', 'password' => $password, 'must_change_password' => false, 'email_verified_at' => now()])->save();

        // Left behind by an interrupted run.
        $admin = User::where('email', 'arya@gmail.com')->firstOrFail();
        CashierShift::withoutOutletScope()->where('user_id', $admin->id)->where('status', 'open')->update(['status' => 'closed', 'closed_at' => now()]);
        Cart::withoutOutletScope()->where('cashier_id', $admin->id)->delete();

        // Stock transfers keep their outlets, so the receiving outlet is permanent.
        Outlet::firstOrCreate(['code' => 'APT-2'], ['name' => 'Outlet Uji 2', 'active' => true]);

        return FnbQueueDisplay::firstOrCreate(['outlet_id' => Outlet::default()->id], ['token' => Str::random(40)])->token;
    });

    if ($slug === 'apitest') {
        echo $token;
    }
}
