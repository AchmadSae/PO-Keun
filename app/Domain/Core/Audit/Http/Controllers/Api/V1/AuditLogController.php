<?php

namespace App\Domain\Core\Audit\Http\Controllers\Api\V1;

use App\Domain\Core\Audit\Http\Resources\AuditLogResource;
use App\Domain\Core\Audit\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    /** Daftar audit log seluruh toko */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'module' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return Pagination::collection(
            AuditLog::query()->with('user:id,name,email')->filter($filters)->latest('created_at')->orderByDesc('id'),
            $request,
            AuditLogResource::class
        );
    }

    /** Pilihan filter audit log */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            /** @var list<array{id: int, name: string}> */
            'users' => User::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
            /** @var list<string> */
            'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
            /** @var list<string> */
            'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
        ]]);
    }

    /** Detail audit log, dengan data sebelum dan sesudah */
    public function show(AuditLog $auditLog): JsonResponse
    {
        return response()->json(['data' => [
            ...(new AuditLogResource($auditLog->load('user:id,name,email')))->resolve(),
            ...$auditLog->only(['auditable_type', 'auditable_id', 'ip_address', 'user_agent']),
            /** @var array<string, mixed>|null */
            'before' => $auditLog->before,
            /** @var array<string, mixed>|null */
            'after' => $auditLog->after,
            /** @var array<string, mixed>|null */
            'meta' => $auditLog->meta,
        ]]);
    }
}
