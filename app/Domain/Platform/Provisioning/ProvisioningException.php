<?php

namespace App\Domain\Platform\Provisioning;

use RuntimeException;

/** Validation or state error raised before/while provisioning. Messages are safe to display. */
class ProvisioningException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'invalid_request')
    {
        parent::__construct($message);
    }
}
