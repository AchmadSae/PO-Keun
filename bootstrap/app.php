<?php

use App\Domain\Core\Cashier\Http\Middleware\EnsureActiveCashierShift;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Http\Middleware\EnforceAbsoluteSessionLifetime;
use App\Http\Middleware\EnsureBotGuard;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePublicRegistrationEnabled;
use App\Http\Middleware\EnsureRecentPasswordConfirmation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ScopeSessionToTenant;
use App\Http\Middleware\SecureHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        using: function () {
            // Central (platform) routes are bound to each central domain so they can
            // never match a tenant host. Tenant routes are registered afterwards by
            // TenancyServiceProvider from routes/tenant.php (ADR-0002).
            foreach (config('tenancy.central_domains') as $domain) {
                Route::middleware('web')
                    ->domain($domain)
                    ->group(base_path('routes/web.php'));

                // Platform webhooks: same central domains, `api` group (no session or CSRF), never a tenant.
                Route::middleware('api')
                    ->domain($domain)
                    ->group(app_path('Domain/Platform/api.php'));
            }
        },
    )
    // Listeners live with their module (ADR-0001). Discovery only scans app/Listeners by default;
    // without this, TransactionPaid -> CommitTransactionStock would silently stop running.
    ->withEvents(discover: [
        app_path('Domain/Core/Sales/Listeners'),
    ])
    // Module commands live with their module (ADR-0001). Laravel only auto-loads app/Console/Commands.
    ->withCommands([
        app_path('Domain/Core/Customer/Console'),
        app_path('Domain/Fnb/Console'),
        app_path('Domain/Platform/Console'),
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            ScopeSessionToTenant::class,
            SecureHeaders::class,
            EnforceAbsoluteSessionLifetime::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // A session is bound to its tenant before anything resolves the user. It must be in the
        // priority list: priority sorting otherwise hoists `auth` ahead of plain web middleware.
        $middleware->appendToPriorityList(
            after: StartSession::class,
            append: ScopeSessionToTenant::class,
        );

        // ADR-0004: the outlet scope must be in place before route-model binding loads a record,
        // otherwise /stock-opnames/{id} etc. would load another outlet's record by id.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCurrentOutlet::class,
        );

        // Guests are sent to the login page of the side they are on: platform or tenant.
        $middleware->redirectGuestsTo(fn (Request $request) => in_array($request->getHost(), config('tenancy.central_domains'), true)
            ? route('platform.login')
            : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => in_array($request->getHost(), config('tenancy.central_domains'), true)
            ? route('platform.tenants.index')
            : route('dashboard'));

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'active_shift' => EnsureActiveCashierShift::class,
            'registration.enabled' => EnsurePublicRegistrationEnabled::class,
            'bot.guard' => EnsureBotGuard::class,
            'step_up' => EnsureRecentPasswordConfirmation::class,
            'password.changed' => EnsurePasswordChanged::class,
            'capability' => EnsureCapability::class,
            'outlet' => ResolveCurrentOutlet::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $exception, Request $request) {
            // Let Laravel handle these natively: validation errors and guest redirects to login.
            if ($exception instanceof ValidationException || $exception instanceof AuthenticationException) {
                return null;
            }

            $status = match (true) {
                $exception instanceof UnauthorizedException => Response::HTTP_FORBIDDEN,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => Response::HTTP_INTERNAL_SERVER_ERROR,
            };

            if ($request->expectsJson()) {
                $message = $exception instanceof UnauthorizedException
                    ? __('Anda tidak memiliki izin untuk mengakses halaman tersebut.')
                    : ($exception->getMessage() ?: Response::$statusTexts[$status] ?? 'Server Error');

                return response()->json([
                    'message' => $message,
                ], $status);
            }

            if (! in_array($status, [
                Response::HTTP_UNAUTHORIZED,
                Response::HTTP_FORBIDDEN,
                Response::HTTP_NOT_FOUND,
                419,
                Response::HTTP_TOO_MANY_REQUESTS,
                Response::HTTP_INTERNAL_SERVER_ERROR,
                Response::HTTP_SERVICE_UNAVAILABLE,
            ], true)) {
                return null;
            }

            return Inertia::render('Error', [
                'status' => $status,
                'homeUrl' => $request->user() ? route('dashboard') : url('/'),
                'homeLabel' => $request->user() ? __('Kembali ke Dashboard') : __('Kembali ke Beranda'),
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
