<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

/**
 * Unit CRUD invariants (P5-02): only a product without variants may carry units (once a product
 * has a variant it is not directly sellable at all, P5-01); a unit's name is unique per product;
 * its barcode, when given, is unique tenant-wide across products, variants and units.
 */
class ProductUnitService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function create(Product $product, array $data): ProductUnit
    {
        $this->assertHasNoVariants($product);
        $this->assertUniqueName($product->id, $data['name']);
        $this->assertUniqueBarcode($data['barcode'] ?? null);

        $unit = ProductUnit::create([
            'product_id' => $product->id,
            'name' => $data['name'],
            'conversion_factor' => max(1, (int) $data['conversion_factor']),
            'sell_price' => (int) ($data['sell_price'] ?? 0),
            'barcode' => $data['barcode'] ?? null,
        ]);

        $this->auditLogService->log(
            event: 'product_unit.created',
            module: 'retail',
            auditable: $unit,
            description: 'Satuan jual baru dibuat.',
            after: $this->auditPayload($unit),
        );

        return $unit;
    }

    public function update(ProductUnit $unit, array $data): ProductUnit
    {
        $this->assertUniqueName($unit->product_id, $data['name'] ?? $unit->name, excludeUnitId: $unit->id);
        $this->assertUniqueBarcode($data['barcode'] ?? null, excludeUnitId: $unit->id);

        $before = $this->auditPayload($unit);

        $unit->update([
            'name' => $data['name'] ?? $unit->name,
            'conversion_factor' => isset($data['conversion_factor']) ? max(1, (int) $data['conversion_factor']) : $unit->conversion_factor,
            'sell_price' => isset($data['sell_price']) ? (int) $data['sell_price'] : $unit->sell_price,
            'barcode' => array_key_exists('barcode', $data) ? $data['barcode'] : $unit->barcode,
        ]);

        $this->auditLogService->log(
            event: 'product_unit.updated',
            module: 'retail',
            auditable: $unit,
            description: 'Satuan jual diperbarui.',
            before: $before,
            after: $this->auditPayload($unit->fresh()),
        );

        return $unit->fresh();
    }

    public function delete(ProductUnit $unit): void
    {
        $before = $this->auditPayload($unit);

        $unit->delete();

        $this->auditLogService->log(
            event: 'product_unit.deleted',
            module: 'retail',
            auditable: $unit,
            description: 'Satuan jual dihapus.',
            before: $before,
        );
    }

    private function assertHasNoVariants(Product $product): void
    {
        if (ProductVariant::where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages([
                'product' => 'Produk yang sudah punya varian tidak bisa diberi satuan jual (varian tidak dijual langsung).',
            ]);
        }
    }

    private function assertUniqueName(int $productId, string $name, ?int $excludeUnitId = null): void
    {
        if (ProductUnit::where('product_id', $productId)->where('name', $name)->when($excludeUnitId, fn ($q, $id) => $q->whereKeyNot($id))->exists()) {
            throw ValidationException::withMessages(['name' => 'Nama satuan ini sudah dipakai di produk yang sama.']);
        }
    }

    private function assertUniqueBarcode(?string $barcode, ?int $excludeUnitId = null): void
    {
        if ($barcode === null || $barcode === '') {
            return;
        }

        $usedByProduct = Product::where('barcode', $barcode)->exists();
        $usedByVariant = ProductVariant::where('barcode', $barcode)->exists();
        $usedByUnit = ProductUnit::where('barcode', $barcode)
            ->when($excludeUnitId, fn ($q, $id) => $q->whereKeyNot($id))
            ->exists();

        if ($usedByProduct || $usedByVariant || $usedByUnit) {
            throw ValidationException::withMessages(['barcode' => 'Barcode ini sudah dipakai produk, varian, atau satuan lain.']);
        }
    }

    private function auditPayload(ProductUnit $unit): array
    {
        return [
            'product_id' => $unit->product_id,
            'name' => $unit->name,
            'conversion_factor' => $unit->conversion_factor,
            'sell_price' => $unit->sell_price,
            'barcode' => $unit->barcode,
        ];
    }
}
