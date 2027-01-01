<?php

namespace App\Support\Api;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An HTTP error that carries the machine-readable `code` of ADR-0008. Outside /api/v1 it is an
 * ordinary HttpException, so shared middleware can throw it for every client.
 */
class ApiException extends HttpException
{
    public function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    public static function appliesTo(Request $request): bool
    {
        return $request->is('api/v1', 'api/v1/*');
    }
}
