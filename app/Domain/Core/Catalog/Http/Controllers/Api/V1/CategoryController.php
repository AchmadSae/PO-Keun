<?php

namespace App\Domain\Core\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Http\Requests\CategoryRequest;
use App\Domain\Core\Catalog\Http\Requests\StoreCategoryRequest;
use App\Domain\Core\Catalog\Http\Resources\CategoryResource;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Services\CategoryService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    /** Daftar kategori */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(
            Category::query()->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('name', "%{$search}%"))->orderBy('name')->orderBy('id'),
            $request,
            CategoryResource::class
        );
    }

    /** Detail kategori */
    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category);
    }

    /** Tambah kategori */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return (new CategoryResource($this->categories->create($request->validated(), $request->file('image'))))->response()->setStatusCode(201);
    }

    /** Ubah kategori */
    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $this->categories->update($category, $request->validated(), $request->file('image'));

        return new CategoryResource($category);
    }

    /** Hapus kategori */
    public function destroy(Category $category): Response
    {
        $this->categories->delete($category);

        return response()->noContent();
    }
}
