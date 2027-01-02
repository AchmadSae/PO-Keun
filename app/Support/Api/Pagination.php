<?php

namespace App\Support\Api;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Lists of /api/v1 (ADR-0008 §4): ?page=&per_page=, 20 by default, never more than 100. */
class Pagination
{
    public const DEFAULT = 20;

    public const MAX = 100;

    /**
     * @param  class-string<JsonResource>  $resource
     * @param  (Closure(Collection): mixed)|null  $prepare  loads what the resource needs for the whole page at once
     */
    public static function collection(Builder $query, Request $request, string $resource, ?Closure $prepare = null): AnonymousResourceCollection
    {
        $page = self::paginate($query, $request);

        if ($prepare) {
            $prepare($page->getCollection());
        }

        return $resource::collection($page);
    }

    /**
     * A list whose rows are not a model with a resource of its own. The documented shape of a row is what $row returns.
     *
     * @param  Closure(mixed): array<string, mixed>  $row
     */
    public static function rows(Builder $query, Request $request, Closure $row): AnonymousResourceCollection
    {
        return JsonResource::collection(self::paginate($query, $request)->through($row));
    }

    /** The page itself, for a list whose rows need the whole page; return it as JsonResource::collection(). */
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
