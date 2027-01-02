<?php

namespace App\Domain\Shared\Sales;

/**
 * What a vertical adds to an order line (P7-07.2): F&B modifiers and a note for the kitchen. Core
 * uses it for the cart, checkout and returns without importing Fnb, which implements it (bound in
 * AppServiceProvider, like Shared\Catalog\VariantLookup).
 *
 * Extras of a line always have the shape
 *   modifiers: list<{id: int|null, group_name: string, name: string, price_delta: int, available: bool}>,
 *   modifier_total: int (price deltas × quantity), note: string|null.
 * Prices come from the catalog, never from the client.
 */
interface LineExtras
{
    /** Longest note on a line. */
    public const NOTE_MAX = 200;

    /**
     * Choices offered per product id; empty when the outlet does not use modifiers.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, list<array{id: int, name: string, min_select: int, max_select: int, is_required: bool, modifiers: list<array{id: int, name: string, price_delta: int}>}>>
     */
    public function choices(array $productIds): array;

    /**
     * Checks the choice against the catalog and returns what attach() and matches() take.
     * $requireMinimum false skips only the "must pick" check, for a screen without a picker.
     *
     * @param  array<int, int>  $modifierIds
     */
    public function select(int $productId, array $modifierIds, ?string $note, bool $requireMinimum): array;

    /** Among $cartIds, the line with exactly this selection; null when there is none. */
    public function matching(array $cartIds, array $selection): ?int;

    public function attach(int $cartId, array $selection): void;

    /**
     * Extras of cart lines at the current catalog price. A modifier that can no longer be chosen
     * stays in the list as `available: false`.
     *
     * @param  array<int, int>  $quantities  cart id => quantity
     * @return array<int, array> cart id => extras, for every id given
     */
    public function forCartLines(array $quantities): array;

    /** Refuses the sale of a cart line whose choice is no longer valid. $title names it in the message. */
    public function ensureSellable(int $cartId, int $productId, string $title, bool $requireMinimum): void;

    /** Copies $extras (from forCartLines) to the sold line, at exactly the price that was charged. */
    public function record(int $transactionDetailId, int $qty, array $extras): void;

    /**
     * Extras of sold lines, as they were sold.
     *
     * @param  array<int, int>  $transactionDetailIds
     * @return array<int, array> transaction detail id => extras, for every id given
     */
    public function forSoldLines(array $transactionDetailIds): array;
}
