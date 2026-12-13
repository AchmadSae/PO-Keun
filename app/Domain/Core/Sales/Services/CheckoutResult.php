<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Sales\Models\Transaction;

/**
 * Outcome of a POS checkout:
 *  - rejected before any write: no transaction, error set (back to the cart);
 *  - sale recorded but the gateway call failed: transaction and error set (to the receipt);
 *  - success: transaction, no error.
 */
final class CheckoutResult
{
    public function __construct(
        public readonly ?Transaction $transaction,
        public readonly ?string $error = null,
    ) {}

    public static function rejected(string $error): self
    {
        return new self(null, $error);
    }
}
