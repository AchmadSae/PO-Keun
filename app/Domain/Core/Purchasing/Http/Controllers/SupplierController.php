<?php

namespace App\Domain\Core\Purchasing\Http\Controllers;

use App\Domain\Core\Purchasing\Http\Requests\SupplierRequest;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Services\SupplierService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class SupplierController extends Controller
{
    use FlashesRefusals;

    public function index()
    {
        $suppliers = Supplier::orderBy('name')->get();

        return Inertia::render('Dashboard/Suppliers/Index', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(SupplierRequest $request)
    {
        Supplier::create($request->validated());

        return back()->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(SupplierRequest $request, Supplier $supplier)
    {
        $supplier->update($request->validated());

        return back()->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy(Supplier $supplier, SupplierService $suppliers)
    {
        return $this->orFlash(function () use ($supplier, $suppliers) {
            $suppliers->delete($supplier);

            return back()->with('success', 'Supplier dihapus.');
        });
    }
}
