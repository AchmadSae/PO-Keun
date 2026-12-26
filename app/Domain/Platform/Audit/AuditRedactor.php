<?php

namespace App\Domain\Platform\Audit;

/** Removes secrets from audit context before it is stored or shown (P6-05). */
class AuditRedactor
{
    private const SENSITIVE = '/password|passwd|secret|token|api[_-]?key|server[_-]?key|authorization|signature|credential|otp/i';

    /** @param  array<string|int, mixed>  $context */
    public static function redact(array $context): array
    {
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key)) {
                $context[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }
}
