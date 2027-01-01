<?php

namespace App\Domain\Core\Purchasing\Http\Controllers\Api\V1;

use App\Domain\Core\Purchasing\Http\Requests\SupplierRequest;
use App\Domain\Core\Purchasing\Http\Resources\SupplierResource;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Services\SupplierService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SupplierController extends Controller
{
    /** Daftar supplier */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(
            Supplier::query()->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($either) => $either
                ->where('name', 'ilike', "%{$search}%")->orWhere('phone', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%")))
                ->orderBy('name')->orderBy('id'),
            $request,
            SupplierResource::class
        );
    }

    /** Detail supplier */
    public function show(Supplier $supplier): SupplierResource
    {
        return new SupplierResource($supplier);
    }

    /** Tambah supplier */
    public function store(SupplierRequest $request): JsonResponse
    {
        return (new SupplierResource(Supplier::create($request->validated())))->response()->setStatusCode(201);
    }

    /** Ubah supplier */
    public function update(SupplierRequest $request, Supplier $supplier): SupplierResource
    {
        $supplier->update($request->validated());

        return new SupplierResource($supplier);
    }

    /** Hapus supplier */
    public function destroy(Supplier $supplier, SupplierService $suppliers): Response
    {
        $suppliers->delete($supplier);

        return response()->noContent();
    }
}
