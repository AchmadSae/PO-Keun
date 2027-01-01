<?php

namespace App\Domain\Core\Purchasing\Services;

use App\Domain\Core\Purchasing\Models\Supplier;
use Illuminate\Validation\ValidationException;

class SupplierService
{
    public function delete(Supplier $supplier): void
    {
        if ($supplier->payables()->exists()) {
            throw ValidationException::withMessages(['supplier' => 'Supplier memiliki hutang, tidak dapat dihapus.']);
        }

        $supplier->delete();
    }
}
