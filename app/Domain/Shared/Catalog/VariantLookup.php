<?php

namespace App\Domain\Shared\Catalog;

/**
 * Retail product variants (ADR-0001, P5-01), looked up without Core importing Retail.
 * Retail's own ProductVariantLookup service implements this and is bound in
 * AppServiceProvider, the same pattern as Shared\Outlet\CurrentOutlet.
 *
 * A match array always has the shape: product_id, product_variant_id, sku, barcode,
 * title (the parent product's), variant_label (e.g. "Merah / L"), description, image,
 * category_id, buy_price, sell_price, stock (outlet-scoped when an outlet id is given,
 * tenant-wide total when null).
 */
interface VariantLookup
{
    /** Among $productIds, those that have at least one variant (so the product itself is not directly sellable). */
    public function productIdsWithVariants(array $productIds): array;

    /** A sellable, active variant matching $code (barcode or sku) at $outletId, or null. */
    public function findByCode(string $code, ?int $outletId): ?array;

    /** One variant's sellable data by id, for a cart/checkout line; null when missing or inactive. */
    public function get(int $productVariantId, ?int $outletId): ?array;

    /**
     * Stock leaving a variant through a sale; mirrors Core\Inventory\StockMutationService::recordSale,
     * but in Retail's own ledger (retail_product_variant_stock_mutations).
     */
    public function deductForSale(
        int $productVariantId,
        int $transactionId,
        ?int $outletId,
        int $qty,
        ?string $invoice = null,
        ?int $userId = null
    ): void;

    /**
     * Variants of $productId, one row per $outletIds entry each (P5-02 price list). Empty when
     * the product has no variants. Each row: product_variant_id, label, sku, prices (outlet id => price).
     */
    public function priceListRows(int $productId, array $outletIds): array;

    /** Sets the outlet price override of one variant (P5-02 price list). */
    public function updatePrice(int $productVariantId, int $outletId, int $sellPrice): void;
}
