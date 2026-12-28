<?php

namespace App\Domain\Retail\Catalog\Http\Controllers;

use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A tenant's reusable library of attribute names (e.g. "Warna", "Ukuran"), P5-01.
 * Simple CRUD, no real invariants beyond the tenant-unique name already enforced by the
 * migration, so unlike ProductVariantController this stays in the controller.
 */
class ProductAttributeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ProductAttribute::orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:retail_product_attributes,name'],
        ]);

        $attribute = ProductAttribute::create($validated);

        return response()->json(['data' => $attribute], 201);
    }

    public function destroy(ProductAttribute $productAttribute): JsonResponse
    {
        if ($productAttribute->values()->exists()) {
            throw ValidationException::withMessages(['attribute' => 'Atribut ini masih dipakai varian produk sehingga tidak bisa dihapus.']);
        }

        $productAttribute->delete();

        return response()->json(['success' => true]);
    }
}
