<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Http\Requests\ModifierGroupRequest;
use App\Domain\Fnb\Http\Resources\ModifierGroupResource;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Services\ModifierGroupService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

class ModifierGroupController extends Controller
{
    public function __construct(private readonly ModifierGroupService $groups) {}

    /** Daftar grup modifier */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(
            ModifierGroup::query()->withCount(['modifiers', 'products'])
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
                ->orderBy('name')->orderBy('id'),
            $request,
            ModifierGroupResource::class
        );
    }

    /** Cari produk untuk grup modifier */
    public function products(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return JsonResource::collection(
            Pagination::paginate(
                Product::query()
                    ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($either) => $either
                        ->where('title', 'ilike', "%{$search}%")->orWhere('sku', 'ilike', "%{$search}%")))
                    ->orderBy('title')->orderBy('id'),
                $request
            )->through(fn (Product $product) => $product->only(['id', 'title', 'sku']))
        );
    }

    /** Detail grup modifier */
    public function show(ModifierGroup $modifierGroup): ModifierGroupResource
    {
        return $this->detail($modifierGroup);
    }

    /** Tambah grup modifier */
    public function store(ModifierGroupRequest $request): JsonResponse
    {
        return $this->detail($this->groups->create($request->payload()))->response()->setStatusCode(201);
    }

    /** Ubah grup modifier */
    public function update(ModifierGroupRequest $request, ModifierGroup $modifierGroup): ModifierGroupResource
    {
        $this->groups->update($modifierGroup, $request->payload());

        return $this->detail($modifierGroup);
    }

    /** Hapus grup modifier */
    public function destroy(ModifierGroup $modifierGroup): Response
    {
        $this->groups->delete($modifierGroup);

        return response()->noContent();
    }

    private function detail(ModifierGroup $group): ModifierGroupResource
    {
        return new ModifierGroupResource($group->load(['modifiers' => fn ($query) => $query->orderBy('id'), 'products:id,title']));
    }
}
