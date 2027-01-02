<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RoleRequest;
use App\Http\Resources\RoleResource;
use App\Support\Api\Pagination;
use App\Support\Auth\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    /** Daftar peran dan izinnya */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(
            Role::query()->with('permissions:id,name')->withCount('users')
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
                ->orderBy('name')->orderBy('id'),
            $request,
            RoleResource::class
        );
    }

    /**
     * Pilihan peran untuk form pengguna
     *
     * @response array{data: list<array{id: int, name: string}>}
     */
    public function options(): JsonResponse
    {
        return response()->json(['data' => Role::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])]);
    }

    /**
     * Semua izin yang bisa diberikan ke peran
     *
     * @response array{data: list<array{id: int, name: string}>}
     */
    public function permissions(Request $request): JsonResponse
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return response()->json(['data' => Permission::query()
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
            ->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])]);
    }

    /** Detail peran */
    public function show(Role $role): RoleResource
    {
        return $this->detail($role);
    }

    /** Tambah peran */
    public function store(RoleRequest $request): JsonResponse
    {
        $role = $this->roles->create($request->user(), $request->validated('name'), $request->permissions(), $request->field());

        return $this->detail($role)->response()->setStatusCode(201);
    }

    /** Ubah peran dan izinnya */
    public function update(RoleRequest $request, Role $role): RoleResource
    {
        return $this->detail($this->roles->update($request->user(), $role, $request->validated('name'), $request->permissions(), $request->field()));
    }

    /** Hapus peran */
    public function destroy(Role $role): Response
    {
        $this->roles->delete($role);

        return response()->noContent();
    }

    private function detail(Role $role): RoleResource
    {
        return new RoleResource($role->load('permissions:id,name')->loadCount('users'));
    }
}
