<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Retail\Catalog\Models\ProductAttribute;
use Illuminate\Validation\ValidationException;

class ProductAttributeService
{
    public function delete(ProductAttribute $attribute): void
    {
        if ($attribute->values()->exists()) {
            throw ValidationException::withMessages(['attribute' => 'Atribut ini masih dipakai varian produk sehingga tidak bisa dihapus.']);
        }

        $attribute->delete();
    }
}
