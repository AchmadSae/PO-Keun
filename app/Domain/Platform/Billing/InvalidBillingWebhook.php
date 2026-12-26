<?php

namespace App\Domain\Platform\Billing;

use RuntimeException;

class InvalidBillingWebhook extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus, public readonly string $category)
    {
        parent::__construct($message);
    }

    public static function notConfigured(string $provider): self
    {
        return new self("{$provider} billing is not configured", 503, 'not_configured');
    }

    public static function badSignature(): self
    {
        return new self('Invalid signature', 403, 'invalid_signature');
    }

    public static function badPayload(): self
    {
        return new self('Invalid payload', 422, 'invalid_payload');
    }
}
