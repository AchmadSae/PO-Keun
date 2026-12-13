<?php

namespace App\Domain\Core\Outlet\Http\Middleware;

use App\Domain\Core\Outlet\Services\OutletService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the current outlet for dashboard requests (ADR-0004). Runs after `auth`, before
 * `capability`, so the outlet's profile override is part of the capability check.
 */
class ResolveCurrentOutlet
{
    public const SESSION_KEY = 'current_outlet_id';

    public function __construct(
        private readonly OutletService $outlets,
        private readonly CurrentOutlet $current
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && Schema::hasTable('outlets')) {
            $chosen = $request->session()->get(self::SESSION_KEY);
            $outlet = $this->outlets->resolveFor($user, $chosen !== null ? (int) $chosen : null);

            $this->current->set($outlet?->id);

            if ($outlet && $outlet->id !== $chosen) {
                $request->session()->put(self::SESSION_KEY, $outlet->id);
            }
        }

        return $next($request);
    }

    /** The outlet belongs to this request only (long-running workers, consecutive test requests). */
    public function terminate(Request $request, Response $response): void
    {
        $this->current->forget();
    }
}
