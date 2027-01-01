<?php

namespace App\Support\Auth;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What happens around signing in, passwords and the own profile. Shared by the Inertia
 * controllers and /api/v1, so both record the same audit events and session state.
 */
class AccountService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** Call after the credentials were accepted. */
    public function startSession(Request $request): User
    {
        $request->session()->regenerate();
        $request->session()->put('security.session_started_at', now()->timestamp);

        $user = $request->user();

        $this->record($request, 'auth.login_succeeded', $user, 'Login berhasil.', 'info', ['remember' => $request->boolean('remember')]);

        return $user;
    }

    public function logout(Request $request): void
    {
        $this->record($request, 'auth.logout', $request->user(), 'Logout berhasil.', 'info');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function changePassword(Request $request, string $currentPassword, string $newPassword): void
    {
        Auth::logoutOtherDevices($currentPassword);

        $request->user()->update([
            'password' => Hash::make($newPassword),
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ]);
        $request->session()->regenerate();
        $request->session()->put('security.session_started_at', now()->timestamp);
        $request->session()->put('auth.password_confirmed_at', time());

        $this->record($request, 'auth.password_changed', $request->user(), 'Password akun diganti.', 'high', ['source' => 'profile']);
    }

    /** Step-up before a sensitive action. Throws when the password is wrong. */
    public function confirmPassword(Request $request, ?string $password): void
    {
        if (! Auth::guard('web')->validate(['email' => $request->user()->email, 'password' => $password])) {
            $this->record($request, 'auth.password_confirmation_failed', $request->user(), 'Konfirmasi password untuk aksi sensitif gagal.', 'warning', [
                'challenge' => session('security.step_up_context'),
            ]);

            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        $challenge = $request->session()->pull('security.step_up_context');

        $this->record($request, 'auth.password_confirmed', $request->user(), 'Password berhasil dikonfirmasi ulang.', 'info', ['challenge' => $challenge]);
        $this->auditLogService->log(
            event: 'security.privileged_action_confirmed',
            module: 'security',
            auditable: $request->user(),
            description: 'Aksi sensitif diotorisasi setelah konfirmasi password.',
            meta: ['severity' => 'high', 'challenge' => $challenge],
        );
    }

    /** @return string a Password broker status */
    public function sendResetLink(Request $request): string
    {
        $status = Password::sendResetLink($request->only('email'));

        $this->record($request, 'auth.password_reset_requested', ['target_label' => $request->email], 'Permintaan reset password dikirim.', 'info');

        return $status;
    }

    /** @return string a Password broker status */
    public function resetPassword(Request $request): string
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET && $user = User::where('email', $request->email)->first()) {
            $this->record($request, 'auth.password_changed', $user, 'Password akun direset melalui email.', 'high', ['source' => 'reset']);
        }

        return $status;
    }

    /** @param array{name: string, email: string} $data */
    public function updateProfile(User $user, array $data, ?UploadedFile $avatar): void
    {
        unset($data['avatar']);

        if ($avatar) {
            if ($user->getRawOriginal('avatar')) {
                Storage::disk('public')->delete($user->getRawOriginal('avatar'));
            }

            $data['avatar'] = $avatar->store('avatars', 'public');
        }

        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
    }

    private function record(Request $request, string $event, mixed $auditable, string $description, string $severity, array $meta = []): void
    {
        $this->auditLogService->log(
            event: $event,
            module: 'auth',
            auditable: $auditable,
            description: $description,
            meta: ['severity' => $severity, 'route' => $request->route()?->getName(), ...$meta],
        );
    }
}
