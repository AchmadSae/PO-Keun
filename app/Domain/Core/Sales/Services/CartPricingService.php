<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Catalog\Services\PricingService;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Sales\LineExtras;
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
        private readonly LineExtras $lineExtras,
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
        return $this->preview($carts, null, [])[1];
    }

    /**
     * Promo pricing of the cart for $customer, and the checkout preview with $options
     * (manual_discount, shipping_cost, redeem_points, voucher).
     *
     * P7-07.2: modifier prices are added after the promo rules, which only look at the product price
     * (as in a QR order). Voucher, points and the manual discount apply to the whole bill.
     *
     * @return array{0: array, 1: array, 2: array} [pricing preview, checkout preview, line extras per cart id]
     */
    public function preview(iterable $carts, ?Customer $customer, array $options): array
    {
        $pricingPreview = $this->pricingService->previewCart($carts, $customer);
        $extras = $this->lineExtras->forCartLines(array_column($pricingPreview['items'], 'qty', 'cart_id'));

        foreach ($pricingPreview['items'] as &$item) {
            $item['modifier_total'] = $extras[$item['cart_id']]['modifier_total'];
        }
        unset($item);

        $modifierTotal = (int) array_sum(array_column($pricingPreview['items'], 'modifier_total'));
        $pricingPreview['summary']['subtotal_after_promo'] += $modifierTotal;

        $checkoutPreview = $this->loyaltyService->previewCheckout($pricingPreview, $customer, $options);
        $checkoutPreview['summary']['modifier_total'] = $modifierTotal;

        return [$pricingPreview, $checkoutPreview, $extras];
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
