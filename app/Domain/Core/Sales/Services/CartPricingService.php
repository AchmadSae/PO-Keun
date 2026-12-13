<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Catalog\Services\PricingService;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * POS cart pricing (P3-09): promo pricing from Catalog plus the loyalty/voucher checkout
 * preview from Customer. The POS screen, the pricing preview endpoint and checkout all
 * go through here, so the Sales context talks to those two services in one place.
 */
class CartPricingService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly LoyaltyService $loyaltyService,
    ) {}

    public function findCustomer(?int $customerId): ?Customer
    {
        return $customerId ? Customer::find($customerId) : null;
    }

    public function findVoucher(?int $voucherId): ?CustomerVoucher
    {
        return $voucherId ? CustomerVoucher::find($voucherId) : null;
    }

    /** Customers offered on the POS screen. */
    public function customers(): Collection
    {
        return Customer::latest()->get();
    }

    /** Checkout preview of the current cart without customer, discount or voucher (POS screen). */
    public function initialPreview(iterable $carts): array
    {
        return $this->loyaltyService->previewCheckout(
            $this->pricingService->previewCart($carts, null)
        );
    }

    /**
     * Promo pricing of the cart for $customer, and the checkout preview with $options
     * (manual_discount, shipping_cost, redeem_points, voucher).
     *
     * @return array{0: array, 1: array} [pricing preview, checkout preview]
     */
    public function preview(iterable $carts, ?Customer $customer, array $options): array
    {
        $pricingPreview = $this->pricingService->previewCart($carts, $customer);

        return [$pricingPreview, $this->loyaltyService->previewCheckout($pricingPreview, $customer, $options)];
    }

    /** Promo badges for the POS product grid. */
    public function productBadges(iterable $products): Collection
    {
        return $this->pricingService->previewProducts($products, null);
    }

    public function tierOptions(): array
    {
        return $this->loyaltyService->tierOptions();
    }

    /** Points, voucher use and tier sync after a sale (inside the checkout transaction). */
    public function finalize(Transaction $transaction, ?Customer $customer, array $checkoutPreview): void
    {
        $this->loyaltyService->finalizeTransaction($transaction, $customer, $checkoutPreview);
    }
}
