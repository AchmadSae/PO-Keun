<?php

namespace App\Domain\Shared\Capabilities;

/**
 * What the current tenant may use (ADR-0003). Business modules depend on this contract
 * only; the resolver that reads the central registry lives in Platform.
 *
 * Capability codes follow `<vertical>.<module>.<action>`, e.g. `core.pos.checkout`,
 * `fnb.qr_order.checkout`. Unknown codes and missing configuration are denied.
 */
interface CapabilityChecker
{
    public function allows(string $code): bool;

    /** Every capability code active for the current tenant, sorted. */
    public function all(): array;

    /** Effective business profile code of the current tenant, or null when none is assigned. */
    public function profile(): ?string;

    /** Drop memoized results (tenant switched, or its profile/subscription changed). */
    public function forget(): void;
}
