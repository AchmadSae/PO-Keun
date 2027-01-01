<?php

namespace App\Http\Requests\Auth;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Same login as the dashboard; too many attempts are a 429 with Retry-After (ADR-0008 §5). */
class ApiLoginRequest extends LoginRequest
{
    public function ensureIsNotRateLimited(): void
    {
        try {
            parent::ensureIsNotRateLimited();
        } catch (ValidationException) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($this->throttleKey())]);
        }
    }
}
