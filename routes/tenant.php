<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureTenantIsActive;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes (ADR-0002)
|--------------------------------------------------------------------------
|
| Every merchant-facing route. The tenant is resolved only from the request
| host via the central `domains` table — never from request input (TEN-004).
| Central domains can never reach these routes. Unknown hosts get a 404.
|
*/

$tenantMiddleware = [
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    EnsureTenantIsActive::class,
];

Route::middleware(['web', ...$tenantMiddleware])
    ->group(base_path('routes/tenant/web.php'));

// ADR-0008: the API of the separate frontend (session and CSRF, not the stateless `api` group).
Route::middleware(['api.v1', ...$tenantMiddleware])
    ->prefix('api/v1')
    ->name('api.v1.')
    ->group(base_path('routes/tenant/api_v1.php'));

Route::middleware(['api', ...$tenantMiddleware])
    ->prefix('api')
    ->group(base_path('routes/tenant/api.php'));
