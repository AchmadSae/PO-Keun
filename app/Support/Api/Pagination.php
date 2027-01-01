<?php

namespace App\Support\Api;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/** Lists of /api/v1 (ADR-0008 §4): ?page=&per_page=, 20 by default, never more than 100. */
class Pagination
{
    public const DEFAULT = 20;

    public const MAX = 100;

    /** @param class-string<JsonResource> $resource */
    public static function collection(Builder $query, Request $request, string $resource): AnonymousResourceCollection
    {
        return $resource::collection(self::paginate($query, $request));
    }

    /** The page itself, for a list whose rows are built with ->through(); return it as JsonResource::collection(). */
    public static function paginate(Builder $query, Request $request): LengthAwarePaginator
    {
        return $query->paginate(self::perPage($request))->withQueryString();
    }

    public static function perPage(Request $request): int
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX],
        ]);

        return (int) ($validated['per_page'] ?? self::DEFAULT);
    }
}
