<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Variant CRUD invariants (P5-01): sku/barcode unique tenant-wide across both products and
 * variants (so POS search never has two matches for the same code), and a product may not
 * carry two variants with the exact same attribute combination.
 */
class ProductVariantService
{
    public function __construct(
        private readonly VariantStockService $variantStockService,
        private readonly AuditLogService $auditLogService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function create(Product $product, array $data, ?int $userId = null): ProductVariant
    {
        $this->assertUniqueCode($data['sku'] ?? null, $data['barcode'] ?? null);
        $this->assertNoDuplicateCombination($product, $data['attributes'] ?? [], excludeVariantId: null);

        return DB::transaction(function () use ($product, $data, $userId) {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $data['sku'] ?? null,
                'barcode' => $data['barcode'] ?? null,
                'buy_price' => (int) ($data['buy_price'] ?? 0),
                'sell_price' => (int) ($data['sell_price'] ?? 0),
                'stock' => (int) ($data['stock'] ?? 0),
                'is_active' => $data['is_active'] ?? true,
            ]);

            foreach ($data['attributes'] ?? [] as $attributeValue) {
                $variant->values()->create([
                    'product_attribute_id' => $attributeValue['product_attribute_id'],
                    'value' => $attributeValue['value'],
                ]);
            }

            $this->variantStockService->recordInitialStock($variant, $userId);

            $this->auditLogService->log(
                event: 'product_variant.created',
                module: 'retail',
                auditable: $variant,
                description: 'Varian produk baru dibuat.',
                after: $this->auditPayload($variant->fresh('values.attribute')),
            );

            return $variant->fresh(['values.attribute', 'outletSettings']);
        });
    }

    public function update(ProductVariant $variant, array $data, ?int $userId = null): ProductVariant
    {
        $this->assertUniqueCode($data['sku'] ?? null, $data['barcode'] ?? null, excludeVariantId: $variant->id);

        if (array_key_exists('attributes', $data)) {
            $this->assertNoDuplicateCombination($variant->product, $data['attributes'], excludeVariantId: $variant->id);
        }

        return DB::transaction(function () use ($variant, $data, $userId) {
            $before = $this->auditPayload($variant->fresh('values.attribute'));

            $variant->update([
                'sku' => $data['sku'] ?? $variant->sku,
                'barcode' => $data['barcode'] ?? $variant->barcode,
                'buy_price' => isset($data['buy_price']) ? (int) $data['buy_price'] : $variant->buy_price,
                'sell_price' => isset($data['sell_price']) ? (int) $data['sell_price'] : $variant->sell_price,
                'is_active' => $data['is_active'] ?? $variant->is_active,
            ]);

            if (array_key_exists('attributes', $data)) {
                $variant->values()->delete();
                foreach ($data['attributes'] as $attributeValue) {
                    $variant->values()->create([
                        'product_attribute_id' => $attributeValue['product_attribute_id'],
                        'value' => $attributeValue['value'],
                    ]);
                }
            }

            if (isset($data['stock'])) {
                $outletId = $this->currentOutlet->idOrDefault();
                if ($outletId !== null) {
                    $this->variantStockService->adjust($variant, $outletId, (int) $data['stock'], 'Penyesuaian manual dari manajemen varian.', $userId);
                }
            }

            $this->auditLogService->log(
                event: 'product_variant.updated',
                module: 'retail',
                auditable: $variant,
                description: 'Varian produk diperbarui.',
                before: $before,
                after: $this->auditPayload($variant->fresh('values.attribute')),
            );

            return $variant->fresh(['values.attribute', 'outletSettings']);
        });
    }

    public function delete(ProductVariant $variant): void
    {
        // The stock ledger is history: it is never removed with its variant (P6-16).
        if ($variant->stockMutations()->exists()) {
            throw ValidationException::withMessages(['variant' => 'Varian ini punya riwayat stok sehingga tidak bisa dihapus. Nonaktifkan "Aktif dijual" agar tidak dijual lagi.']);
        }

        $before = $this->auditPayload($variant->fresh('values.attribute'));

        $variant->delete();

        $this->auditLogService->log(
            event: 'product_variant.deleted',
            module: 'retail',
            auditable: $variant,
            description: 'Varian produk dihapus.',
            before: $before,
        );
    }

    private function assertUniqueCode(?string $sku, ?string $barcode, ?int $excludeVariantId = null): void
    {
        if ($sku !== null && $sku !== '') {
            $usedByProduct = Product::where('sku', $sku)->exists();
            $usedByVariant = ProductVariant::where('sku', $sku)->when($excludeVariantId, fn ($q, $id) => $q->whereKeyNot($id))->exists();

            if ($usedByProduct || $usedByVariant) {
                throw ValidationException::withMessages(['sku' => 'SKU ini sudah dipakai produk atau varian lain.']);
            }
        }

        if ($barcode !== null && $barcode !== '') {
            $usedByProduct = Product::where('barcode', $barcode)->exists();
            $usedByVariant = ProductVariant::where('barcode', $barcode)->when($excludeVariantId, fn ($q, $id) => $q->whereKeyNot($id))->exists();
            $usedByUnit = ProductUnit::where('barcode', $barcode)->exists();

            if ($usedByProduct || $usedByVariant || $usedByUnit) {
                throw ValidationException::withMessages(['barcode' => 'Barcode ini sudah dipakai produk, varian, atau satuan lain.']);
            }
        }
    }

    private function assertNoDuplicateCombination(Product $product, array $attributes, ?int $excludeVariantId): void
    {
        $signature = collect($attributes)
            ->map(fn ($attributeValue) => $attributeValue['product_attribute_id'].':'.$attributeValue['value'])
            ->sort()
            ->implode('|');

        $siblings = ProductVariant::where('product_id', $product->id)
            ->with('values')
            ->when($excludeVariantId, fn ($q, $id) => $q->whereKeyNot($id))
            ->get();

        foreach ($siblings as $sibling) {
            $siblingSignature = $sibling->values
                ->map(fn ($value) => $value->product_attribute_id.':'.$value->value)
                ->sort()
                ->implode('|');

            if ($siblingSignature === $signature) {
                throw ValidationException::withMessages(['attributes' => 'Kombinasi atribut ini sudah dipakai varian lain di produk yang sama.']);
            }
        }
    }

    private function auditPayload(ProductVariant $variant): array
    {
        return [
            'product_id' => $variant->product_id,
            'sku' => $variant->sku,
            'barcode' => $variant->barcode,
            'buy_price' => $variant->buy_price,
            'sell_price' => $variant->sell_price,
            'is_active' => $variant->is_active,
            'label' => $variant->label(),
        ];
    }
}
