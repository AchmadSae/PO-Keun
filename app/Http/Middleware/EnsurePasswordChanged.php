<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provisioned tenant admins receive a one-time password and must replace it
 * before using the dashboard (PRD §12.2 step 6).
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs('profile.*', 'password.update', 'logout')) {
            if ($request->expectsJson()) {
                abort(Response::HTTP_FORBIDDEN, __('Silakan ganti password sementara Anda terlebih dahulu.'));
            }

            return redirect()->route('profile.edit')
                ->with('warning', __('Silakan ganti password sementara Anda terlebih dahulu.'));
        }

        return $next($request);
    }
}
