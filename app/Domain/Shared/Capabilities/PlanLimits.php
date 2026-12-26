<?php

namespace App\Domain\Shared\Capabilities;

use Illuminate\Validation\ValidationException;

/**
 * Numeric limits of the current tenant's plan, e.g. `outlets` or `users` (P6-03).
 * Business modules ask this contract; Platform resolves it from the subscription.
 *
 * A plan that does not name a key has no limit on it. A tenant without a granting
 * subscription has none left (limit 0), consistent with deny by default (ADR-0003).
 * Existing data above a limit is never removed: the limit only stops adding more.
 */
interface PlanLimits
{
    /** The limit for $key, or null when unlimited (or outside any tenant). */
    public function limit(string $key): ?int;

    /**
     * Refuse to add one more when $current already reached the limit of $key.
     *
     * @param  string  $label  what is being counted, in the message ("outlet")
     * @param  string  $field  the form field that carries the error
     *
     * @throws ValidationException
     */
    public function ensureWithin(string $key, int $current, string $label, string $field): void;
}
