<?php

namespace App\Support\Api;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The error body of /api/v1: {"message", "code", "errors"?} (ADR-0008 §5). Never a redirect, and
 * never an internal detail such as a model class or an exception message of a server error.
 */
class ApiErrorRenderer
{
    public static function render(Throwable $exception): ?JsonResponse
    {
        if ($exception instanceof HttpResponseException) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return self::json($exception->status, 'validation_failed', $exception->getMessage(), ['errors' => $exception->errors()]);
        }

        if ($exception instanceof AuthenticationException) {
            return self::json(401, 'unauthenticated', __('Anda belum masuk atau sesi sudah berakhir.'));
        }

        $status = match (true) {
            $exception instanceof UnauthorizedException => 403,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };

        if ($exception instanceof ApiException) {
            return self::json($status, $exception->errorCode, $exception->getMessage());
        }

        [$code, $message] = match (true) {
            $status === 401 => ['unauthenticated', __('Anda belum masuk atau sesi sudah berakhir.')],
            $status === 403 => ['forbidden', $exception instanceof UnauthorizedException || in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true)
                ? __('Anda tidak memiliki izin untuk mengakses halaman tersebut.')
                : $exception->getMessage()],
            $status === 404 => ['not_found', __('Data tidak ditemukan.')],
            $status === 419 => ['csrf_token_mismatch', __('Sesi Anda sudah berakhir. Muat ulang lalu coba lagi.')],
            $status === 429 => ['too_many_requests', __('Terlalu banyak permintaan. Coba lagi nanti.')],
            $status >= 500 => ['server_error', __('Terjadi kesalahan pada server.')],
            default => ['bad_request', __('Permintaan tidak dapat diproses.')],
        };

        return self::json($status, $code, $message, [], $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
    }

    private static function json(int $status, string $code, string $message, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code, ...$extra], $status, $headers);
    }
}
