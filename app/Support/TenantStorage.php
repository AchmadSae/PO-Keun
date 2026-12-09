<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Tenant-aware public file URLs (ADR-0002: file paths must be tenant-aware).
 *
 * Uploads go to the `public` disk. Inside a tenant, stancl's filesystem bootstrapper
 * points that disk at storage/tenant<id>/app/public, and files are served through
 * the tenant-scoped /tenancy/assets route via tenant_asset(), so one tenant can never
 * address another tenant's files.
 */
class TenantStorage
{
    /** Public URL for a stored path, e.g. "products/abc.png". Absolute URLs pass through. */
    public static function url(?string $path, ?string $directory = null): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $relative = static::relative($path, $directory);

        return tenancy()->initialized
            ? tenant_asset($relative)
            : asset('storage/'.$relative);
    }

    /** Absolute filesystem path for a stored path, or null when the file is missing. */
    public static function localPath(?string $path, ?string $directory = null): ?string
    {
        if (! $path || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return null;
        }

        $relative = static::relative($path, $directory);

        return Storage::disk('public')->exists($relative)
            ? Storage::disk('public')->path($relative)
            : null;
    }

    /** Normalise legacy values ("/storage/x", "storage/x", bare file names) to a disk-relative path. */
    public static function relative(string $path, ?string $directory = null): string
    {
        $path = ltrim($path, '/');

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        if ($directory !== null && ! str_contains($path, '/')) {
            $path = trim($directory, '/').'/'.$path;
        }

        return $path;
    }
}
