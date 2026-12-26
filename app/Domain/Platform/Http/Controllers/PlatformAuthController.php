<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Platform operator login on the `platform` guard (central DB only, TEN-005). */
class PlatformAuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Platform/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('platform')->attempt([...$credentials, 'status' => 'active'], $request->boolean('remember'))) {
            PlatformAuditEvent::record('platform.login_failed', null, ['email' => $credentials['email']], 'guest');

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::guard('platform')->user();
        $user->forceFill(['last_login_at' => now()])->save();
        PlatformAuditEvent::record('platform.login', null, [], 'platform_user', (string) $user->id);

        return redirect()->intended(route('platform.tenants.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($user = Auth::guard('platform')->user()) {
            PlatformAuditEvent::record('platform.logout', null, [], 'platform_user', (string) $user->id);
        }

        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.login');
    }
}
