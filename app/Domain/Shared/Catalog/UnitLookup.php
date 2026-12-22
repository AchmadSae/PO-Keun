<?php

namespace App\Domain\Shared\Catalog;

/**
 * Optional alternate selling units for a Retail product (ADR-0001, P5-02), looked up without
 * Core importing Retail. Retail's own ProductUnitLookup service implements this and is bound in
 * AppServiceProvider, the same pattern as Shared\Catalog\VariantLookup.
 *
 * Unlike a variant, a unit does not carry its own stock: it is only a different way to sell the
 * SAME base product stock (ADR-0004). conversion_factor says how many base units make up one of
 * this unit (e.g. "Dus" with conversion_factor 12 over a base unit of "Pcs"); the caller is
 * responsible for multiplying a sold quantity by it before touching the product's own stock.
 *
 * A match array always has the shape: product_id, product_unit_id, name, conversion_factor,
 * sell_price, barcode.
 */
interface UnitLookup
{
    /** Units of $productId, for display (e.g. a unit picker at POS, or the product edit page). Empty when it has none. */
    public function unitsForProduct(int $productId): array;

    /** Units for every id in $productIds, keyed by product id (only products that have at least one unit are present). */
    public function unitsForProducts(array $productIds): array;

    /** One unit's data by id, or null when missing. */
    public function get(int $productUnitId): ?array;

    /** A unit matching $code (its own barcode), or null. */
    public function findByCode(string $code): ?array;
}
