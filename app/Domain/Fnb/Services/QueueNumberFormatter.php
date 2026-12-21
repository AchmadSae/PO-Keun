<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Shared\Capabilities\CapabilityChecker;

/**
 * The customer-facing queue number (P4-04): "INV-001" by default. The prefix and the
 * minimum digit padding are configurable per tenant (`tenant_profiles.config`), the same
 * mechanism as the QR session TTL (see TableService).
 */
class QueueNumberFormatter
{
    private const DEFAULT_PREFIX = 'INV-';

    private const DEFAULT_PAD = 3;

    public function __construct(private readonly CapabilityChecker $capabilities) {}

    public function format(int $number): string
    {
        $prefix = (string) $this->capabilities->config('fnb.queue_number_prefix', self::DEFAULT_PREFIX);
        $pad = (int) $this->capabilities->config('fnb.queue_number_pad', self::DEFAULT_PAD);

        return $prefix.str_pad((string) $number, max($pad, 1), '0', STR_PAD_LEFT);
    }
}
