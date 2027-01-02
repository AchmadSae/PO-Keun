<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ApiLoginRequest;
use App\Support\Auth\AccountService;
use App\Support\BotGuard;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /** Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) */
    public function form(): JsonResponse
    {
        $botGuard = BotGuard::payload();

        return response()->json(['data' => ['bot_guard' => [
            'enabled' => (bool) $botGuard['enabled'],
            'token_field' => $botGuard['token_field'],
            'token' => $botGuard['token'],
            'honeypot_field' => $botGuard['honeypot_field'],
        ]]]);
    }

    /** Masuk */
    #[BodyParameter('remember', 'Tetap masuk setelah browser ditutup.', required: false, type: 'bool')]
    #[BodyParameter('bot_guard_token', 'Isi `bot_guard.token` dari `GET /api/v1/auth/form`; nama kolomnya ada di `bot_guard.token_field`. Wajib bila `bot_guard.enabled`.', required: false, type: 'string')]
    #[BodyParameter('company_website', 'Jebakan bot, dibiarkan kosong; nama kolomnya ada di `bot_guard.honeypot_field`.', required: false, type: 'string|null')]
    public function login(ApiLoginRequest $request): JsonResponse
    {
        $request->authenticate();
        $user = $this->accounts->startSession($request);

        return response()->json(['data' => [
            'user' => $user->only(['id', 'name', 'email']),
            'email_verified' => $user->hasVerifiedEmail(),
            'must_change_password' => (bool) $user->must_change_password,
        ]]);
    }

    /** Keluar */
    public function logout(Request $request): Response
    {
        $this->accounts->logout($request);

        return response()->noContent();
    }

    /** Minta link reset password; jawabannya sama untuk email yang tidak punya akun */
    public function forgotPassword(Request $request): Response
    {
        $request->validate(['email' => ['required', 'email']]);

        if ($this->accounts->sendResetLink($request) === Password::RESET_THROTTLED) {
            abort(429);
        }

        return response()->noContent();
    }

    /** Buat password baru dengan token dari email */
    public function resetPassword(Request $request): Response
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = $this->accounts->resetPassword($request);

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [trans($status)]]);
        }

        return response()->noContent();
    }

    /** Ganti password sendiri, termasuk password sekali pakai */
    public function changePassword(Request $request): Response
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Rules\Password::defaults(), 'confirmed'],
        ]);

        $this->accounts->changePassword($request, $validated['current_password'], $validated['password']);

        return response()->noContent();
    }

    /** Konfirmasi password sebelum aksi sensitif */
    public function confirmPassword(Request $request): Response
    {
        $validated = $request->validate(['password' => ['required', 'string']]);

        $this->accounts->confirmPassword($request, $validated['password']);

        return response()->noContent();
    }
}
