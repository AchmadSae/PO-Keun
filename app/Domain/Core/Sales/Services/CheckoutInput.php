<?php

namespace App\Domain\Core\Sales\Services;

/** POS checkout input, read from the request by the controller exactly as before P3-09. */
final class CheckoutInput
{
    public function __construct(
        public readonly int $cashierId,
        public readonly bool $payLater,
        /** Raw `payment_gateway` input; ignored for pay-later, lower-cased by the service. */
        public readonly mixed $paymentGateway,
        public readonly bool $hasDueDate,
        public readonly mixed $dueDate,
        public readonly int $manualDiscount,
        public readonly int $shippingCost,
        public readonly int $redeemPoints,
        public readonly int $cash,
        /** Raw request value, stored on the transaction/receivable as before. */
        public readonly mixed $customerId,
        /** Customer looked up for pricing/loyalty (null when the field was not filled). */
        public readonly ?int $customerLookupId,
        public readonly ?int $voucherId,
        public readonly mixed $bankAccountId,
        /** Refuse the sale when a line would take stock below zero (/api/v1). */
        public readonly bool $requireStock = false,
        /** Refuse a line whose required modifiers are not picked (/api/v1; the dashboard page has no picker). */
        public readonly bool $requireModifiers = false,
    ) {}
}
