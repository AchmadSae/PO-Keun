<?php

namespace App\Domain\Shared\Sales;

/**
 * Where an order is served (P7-07.2): dine-in or takeaway, and the table. Implemented by Fnb, used
 * by the Core cart and checkout. Everything is per cashier at the current outlet.
 *
 * An order has the shape order_type: 'dine_in'|'takeaway', table: {id: int|null, name: string}|null.
 */
interface OrderContext
{
    public const DINE_IN = 'dine_in';

    public const TAKEAWAY = 'takeaway';

    /**
     * Tables the cashier can pick at the current outlet; empty when the outlet has none.
     *
     * @return list<array{id: int, name: string, capacity: int|null, location: string|null}>
     */
    public function tables(): array;

    /** The order of the active cart; null when nothing is chosen. */
    public function current(int $cashierId): ?array;

    /** Sets the order of the active cart; $orderType null clears it. The table must be an active one of this outlet. */
    public function choose(int $cashierId, ?string $orderType, ?int $tableId): void;

    /** Parks the order together with the cart. */
    public function hold(int $cashierId, string $holdId): void;

    /** Brings back the order of a held cart, in place of the active one. */
    public function resume(int $cashierId, string $holdId): void;

    public function forget(int $cashierId, string $holdId): void;

    /** @return array<string, array> hold id => order */
    public function held(int $cashierId): array;

    /** Moves the order of the active cart to the sale. */
    public function record(int $cashierId, int $transactionId, ?int $outletId): void;

    /**
     * @param  array<int, int>  $transactionIds
     * @return array<int, array> transaction id => order, only for sales that have one
     */
    public function forSales(array $transactionIds): array;

    /**
     * Queue numbers as the customer sees them (P7-07.3), e.g. "INV-001".
     *
     * @param  array<int, int>  $transactionIds
     * @return array<int, string> transaction id => number, only for sales in the kitchen queue
     */
    public function queueNumbers(array $transactionIds): array;
}
