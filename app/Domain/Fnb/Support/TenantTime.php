<?php

namespace App\Domain\Fnb\Support;

use Carbon\Carbon;
use Throwable;

/** Times typed without an offset are in the tenant's timezone, not the server's (UTC). */
class TenantTime
{
    public static function zone(): string
    {
        return tenant('timezone') ?: config('app.timezone');
    }

    /** The same moment with its offset, so `after:now` compares correctly. Anything that is not a time is left to validation. */
    public static function withOffset(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        try {
            return Carbon::parse($value, self::zone())->toIso8601String();
        } catch (Throwable) {
            return $value;
        }
    }
}
