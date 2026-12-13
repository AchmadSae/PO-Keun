<?php

namespace App\Domain\Shared\Outlet;

/**
 * The outlet the current request works in (ADR-0004). Business modules and the
 * capability resolver depend on this contract only; Core\Outlet implements it.
 *
 * Null means "no outlet context" (queued jobs, webhooks, console, guests): models
 * using BelongsToOutlet are then not filtered, and new rows go to the default outlet
 * unless the caller sets outlet_id (e.g. a QR order takes its table's outlet).
 */
interface CurrentOutlet
{
    public function id(): ?int;

    /** The current outlet, or the tenant's default outlet when none is set (new records). */
    public function idOrDefault(): ?int;

    /** The outlet's business profile override, or null to use the tenant default. */
    public function businessProfile(): ?string;

    public function set(?int $outletId): void;

    /** Drop the current outlet (tenant switched, request finished). */
    public function forget(): void;
}
