<?php

namespace App\Domain\Core\Catalog\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Services\StockMutationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/**
 * Creating, changing and deleting a product with its image, opening stock and audit trail. Used by
 * the dashboard, /api/v1 and the CSV import (P7-12.4). Data must already satisfy ProductRequest.
 */
class ProductService
{
    private const FIELDS = ['barcode', 'sku', 'title', 'description', 'category_id', 'buy_price', 'sell_price'];

    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly AuditLogService $auditLogService,
        private readonly CatalogImages $images
    ) {}

    /** The opening stock goes to the current outlet. */
    public function create(array $data, ?UploadedFile $image, ?int $userId): Product
    {
        return $this->images->saving('products', $image, null, function (array $stored) use ($data, $userId) {
            $product = Product::create([...$this->attributes($data), 'stock' => $data['stock'], ...$stored]);

            $this->stockMutationService->recordInitialStock($product, $userId);
            $this->auditLogService->log(
                event: 'product.created',
                module: 'products',
                auditable: $product,
                description: 'Produk baru dibuat.',
                after: $this->auditPayload($product->fresh())
            );

            return $product;
        });
    }

    /** Replaces every field; a missing description is emptied, a missing image is kept. */
    public function update(Product $product, array $data, ?UploadedFile $image = null): void
    {
        $this->images->saving('products', $image, $product->getRawOriginal('image'), function (array $stored) use ($product, $data) {
            $before = $this->auditPayload($product);
            $product->update([...$this->attributes($data), ...$stored]);

            $this->logUpdate($product, $before);
        });
    }

    public function delete(Product $product): void
    {
        $before = $this->auditPayload($product);

        $this->images->deleting('products', $product, 'product', 'Produk ini sudah dipakai di transaksi, pembelian, atau stok varian sehingga tidak bisa dihapus.');

        $this->auditLogService->log(
            event: 'product.deleted',
            module: 'products',
            auditable: $product,
            description: 'Produk dihapus.',
            before: $before
        );
    }

    private function attributes(array $data): array
    {
        return [
            'description' => null,
            ...Arr::only($data, self::FIELDS),
            'requires_batch_tracking' => (bool) ($data['requires_batch_tracking'] ?? false),
        ];
    }

    private function logUpdate(Product $product, array $before): void
    {
        $after = $this->auditPayload($product->fresh());

        $this->auditLogService->log(
            event: 'product.updated',
            module: 'products',
            auditable: $product,
            description: 'Data produk diperbarui.',
            before: $before,
            after: $after
        );

        $prices = ['buy_price', 'sell_price'];
        if (Arr::only($before, $prices) !== Arr::only($after, $prices)) {
            $this->auditLogService->log(
                event: 'product.price_updated',
                module: 'products',
                auditable: $product,
                description: 'Harga produk diperbarui.',
                before: Arr::only($before, $prices),
                after: Arr::only($after, $prices)
            );
        }
    }

    private function auditPayload(Product $product): array
    {
        return $this->auditLogService->only($product->toArray(), [
            'title',
            'barcode',
            'sku',
            'buy_price',
            'sell_price',
            'stock',
            'category_id',
            'requires_batch_tracking',
        ]);
    }
}
