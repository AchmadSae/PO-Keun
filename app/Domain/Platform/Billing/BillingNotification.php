<?php

namespace App\Domain\Platform\Billing;

/** A provider notification after its signature was verified, in one shape for every provider. */
final class BillingNotification
{
    /** @param  array<string, mixed>  $payload  already stripped of signature fields */
    public function __construct(
        public readonly string $provider,
        public readonly string $eventId,
        public readonly string $invoiceNumber,
        public readonly string $providerStatus,
        public readonly string $status, // paid | pending | failed
        public readonly ?int $amount,
        public readonly ?string $providerRef,
        public readonly array $payload,
    ) {}
}
