<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Core\Sales\Events\CashierSaleRecorded;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Sales\LineExtras;
use App\Domain\Shared\Sales\OrderContext;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * POS checkout (P3-09, ADR-0001 rule 5; moved unchanged from TransactionController::store):
 * locks the cashier's open shift, prices the cart, writes the transaction, its lines and
 * profit rows, commits stock to the ledger, clears the cart, finalizes loyalty, opens a
 * receivable for pay-later, then asks the payment gateway for a payment link.
 */
class CheckoutService
{
    public function __construct(
        private readonly CashierShiftService $cashierShiftService,
        private readonly CartPricingService $cartPricing,
        private readonly CartService $cartService,
        private readonly SaleStockService $saleStockService,
        private readonly PaymentGatewayManager $paymentGatewayManager,
        private readonly VariantLookup $variantLookup,
        private readonly UnitLookup $unitLookup,
        private readonly LineExtras $lineExtras,
        private readonly OrderContext $orderContext,
    ) {}

    /** Shift summary and payment options for the POS screen of $userId. */
    public function screenContext(int $userId): array
    {
        $activeShift = $this->cashierShiftService->getActiveShiftForUser($userId);
        $paymentSetting = PaymentSetting::first();

        $defaultGateway = $paymentSetting?->default_gateway ?? 'cash';
        if (
            $defaultGateway !== 'cash'
            && (! $paymentSetting || ! $paymentSetting->isGatewayReady($defaultGateway))
        ) {
            $defaultGateway = 'cash';
        }

        return [
            'paymentGateways' => $paymentSetting?->enabledGateways() ?? [],
            'defaultPaymentGateway' => $defaultGateway,
            // Active bank accounts for bank transfer
            'bankAccounts' => BankAccount::active()->ordered()->get(),
            'shiftSummary' => $this->cashierShiftService->summarizeForDisplay($activeShift),
        ];
    }

    public function checkout(CheckoutInput $input): CheckoutResult
    {
        $isPayLater = $input->payLater;
        $paymentGateway = $isPayLater ? null : $input->paymentGateway;
        if ($paymentGateway) {
            $paymentGateway = strtolower($paymentGateway);
        }
        $paymentSetting = null;

        if ($isPayLater && ! $input->hasDueDate) {
            return CheckoutResult::rejected('Tanggal jatuh tempo wajib diisi untuk nota barang.');
        }

        if ($paymentGateway) {
            $paymentSetting = PaymentSetting::first();

            if (! $paymentSetting || ! $paymentSetting->isGatewayReady($paymentGateway)) {
                return CheckoutResult::rejected('Gateway pembayaran belum dikonfigurasi.');
            }
        }

        $length = 10;
        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= rand(0, 1) ? rand(0, 9) : chr(rand(ord('a'), ord('z')));
        }

        $invoice = 'TRX-'.Str::upper($random);
        $isCashPayment = empty($paymentGateway) && ! $isPayLater;
        $manualDiscount = max(0, $input->manualDiscount);
        $shippingCost = max(0, $input->shippingCost);
        $requestedRedeemPoints = max(0, $input->redeemPoints);
        $cashAmount = $isCashPayment ? max(0, $input->cash) : 0;
        $customer = $this->cartPricing->findCustomer($input->customerLookupId);
        $voucher = $this->cartPricing->findVoucher($input->voucherId);

        $transaction = DB::transaction(function () use (
            $input,
            $invoice,
            $cashAmount,
            $paymentGateway,
            $isCashPayment,
            $isPayLater,
            $manualDiscount,
            $shippingCost,
            $requestedRedeemPoints,
            $customer,
            $voucher
        ) {
            $activeShift = $this->cashierShiftService->requireActiveShiftForUser(
                $input->cashierId,
                lockForUpdate: true
            );

            $carts = $this->cartService->activeLines($input->cashierId);

            if ($carts->isEmpty()) {
                throw new ApiException(422, 'cart_empty', 'Keranjang kosong.');
            }

            // P7-07.2: a modifier can be switched off while the order was on hold.
            foreach ($carts as $cart) {
                $this->lineExtras->ensureSellable($cart->id, (int) $cart->product_id, (string) $cart->product?->title, $input->requireModifiers);
            }

            [$pricingPreview, $checkoutPreview, $lineExtras] = $this->cartPricing->preview($carts, $customer, [
                'manual_discount' => $manualDiscount,
                'shipping_cost' => $shippingCost,
                'redeem_points' => $requestedRedeemPoints,
                'voucher' => $voucher,
            ]);
            $pricingItems = collect($pricingPreview['items']);
            $subtotalAfterPromo = (int) data_get($pricingPreview, 'summary.subtotal_after_promo', 0);
            $voucherDiscount = (int) data_get($checkoutPreview, 'summary.voucher_discount_total', 0);
            $loyaltyDiscount = (int) data_get($checkoutPreview, 'summary.loyalty_discount_total', 0);
            $appliedManualDiscount = (int) data_get($checkoutPreview, 'summary.manual_discount_total', 0);
            $grandTotal = (int) data_get($checkoutPreview, 'summary.grand_total', 0);

            // P6-10: cash must cover the total. Thrown inside the transaction, so nothing is
            // written, the shift lock is released and the cart stays as it was.
            if ($isCashPayment && $cashAmount < $grandTotal) {
                throw ValidationException::withMessages([
                    'cash' => 'Uang tunai kurang dari total belanja (Rp '.number_format($grandTotal, 0, ',', '.').').',
                ]);
            }

            $changeAmount = $isCashPayment ? max(0, $cashAmount - $grandTotal) : 0;

            $transaction = Transaction::create([
                // ADR-0004: a sale belongs to the outlet of the shift it is rung up in.
                'outlet_id' => $activeShift->outlet_id,
                'cashier_id' => $input->cashierId,
                'cashier_shift_id' => $activeShift->id,
                'customer_id' => $input->customerId,
                'invoice' => $invoice,
                'cash' => $cashAmount,
                'change' => $changeAmount,
                'discount' => $appliedManualDiscount,
                'loyalty_points_redeemed' => (int) data_get($checkoutPreview, 'summary.applied_redeem_points', 0),
                'loyalty_discount_total' => $loyaltyDiscount,
                'customer_voucher_discount' => $voucherDiscount,
                'customer_voucher_code' => data_get($checkoutPreview, 'voucher.code'),
                'customer_voucher_name' => data_get($checkoutPreview, 'voucher.name'),
                'shipping_cost' => $shippingCost,
                'grand_total' => $grandTotal,
                'payment_method' => $isPayLater ? 'pay_later' : ($paymentGateway ?: 'cash'),
                'payment_status' => $isCashPayment ? 'paid' : ($isPayLater ? 'unpaid' : 'pending'),
                'bank_account_id' => $paymentGateway === 'bank_transfer' ? $input->bankAccountId : null,
            ]);

            foreach ($carts as $cart) {
                $pricingItem = $pricingItems->firstWhere('cart_id', $cart->id);
                $lineTotal = (int) data_get($pricingItem, 'line_total', $cart->price);
                $linePromoDiscount = (int) data_get($pricingItem, 'line_discount_total', 0);
                $baseUnitPrice = (int) data_get($pricingItem, 'base_unit_price', $cart->product->sell_price);
                $unitPrice = (int) data_get($pricingItem, 'effective_unit_price', $cart->product->sell_price);

                // P5-01: a sold variant keeps its own sku/barcode/buy_price on the line, same as
                // ADR-0005 already does for a plain product (TransactionDetail::booted).
                $variant = $cart->product_variant_id
                    ? $this->variantLookup->get($cart->product_variant_id, $transaction->outlet_id)
                    : null;
                // P5-02: a line sold by an alternate unit (e.g. "Dus" of 12) costs as many base
                // units as the conversion factor says, even though qty here counts units sold.
                $unit = $cart->product_unit_id ? $this->unitLookup->get($cart->product_unit_id) : null;
                $buyPrice = match (true) {
                    (bool) $variant => (int) $variant['buy_price'],
                    (bool) $unit => (int) $cart->product->buy_price * (int) $unit['conversion_factor'],
                    default => (int) $cart->product->buy_price,
                };

                $detail = $transaction->details()->make([
                    'transaction_id' => $transaction->id,
                    'product_id' => $cart->product_id,
                    'product_variant_id' => $cart->product_variant_id,
                    'variant_label' => $variant['variant_label'] ?? null,
                    'product_unit_id' => $cart->product_unit_id,
                    'unit_label' => $unit['name'] ?? null,
                    'qty' => $cart->qty,
                    'base_unit_price' => $baseUnitPrice,
                    'unit_price' => $unitPrice,
                    'price' => $lineTotal,
                    'discount_total' => $linePromoDiscount,
                    'pricing_rule_id' => data_get($pricingItem, 'pricing_rule.id'),
                    'pricing_rule_name' => data_get($pricingItem, 'pricing_rule.name'),
                    'pricing_rule_kind' => data_get($pricingItem, 'pricing_rule.kind'),
                    'pricing_group_key' => data_get($pricingItem, 'pricing_group_key'),
                    'pricing_group_label' => data_get($pricingItem, 'pricing_group_label'),
                ]);

                if ($variant) {
                    // product_title/sku/barcode are not mass-assignable (ADR-0005 sets them only
                    // through TransactionDetail::booted()); set directly so the variant's own
                    // sku/barcode survive instead of being overwritten by the parent product's.
                    $detail->product_title = $cart->product->title;
                    $detail->product_sku = $variant['sku'];
                    $detail->product_barcode = $variant['barcode'];
                }

                $detail->save();
                $extras = $lineExtras[$cart->id];
                $this->lineExtras->record($detail->id, (int) $cart->qty, $extras);

                // The order's manual discount is allocated to lines by their share of the subtotal.
                $total_buy_price = $buyPrice * $cart->qty;
                $lineRevenue = $lineTotal + $extras['modifier_total'];
                $lineShare = $subtotalAfterPromo > 0 ? $lineRevenue / $subtotalAfterPromo : 0;
                $allocatedManualDiscount = (int) round($appliedManualDiscount * $lineShare);
                $netSellPrice = max(0, $lineRevenue - $allocatedManualDiscount);
                $profits = $netSellPrice - $total_buy_price;

                $transaction->profits()->create([
                    'outlet_id' => $transaction->outlet_id,
                    'transaction_id' => $transaction->id,
                    'total' => $profits,
                ]);
            }

            // Stock out + one `sale` row per line in the stock ledger (P3-07), same database transaction.
            $this->saleStockService->commit($transaction, $input->cashierId, $input->requireStock);

            $this->orderContext->record($input->cashierId, $transaction->id, $transaction->outlet_id);
            Cart::where('cashier_id', $input->cashierId)->active()->delete();

            $this->cartPricing->finalize($transaction, $customer, $checkoutPreview);

            if ($isPayLater) {
                Receivable::create([
                    'outlet_id' => $transaction->outlet_id,
                    'customer_id' => $input->customerId,
                    'transaction_id' => $transaction->id,
                    'invoice' => $invoice,
                    'total' => $grandTotal,
                    'paid' => 0,
                    'due_date' => $input->dueDate,
                    'status' => 'unpaid',
                ]);
            }

            // Last, so a listener that locks rows (the F&B queue number) holds them only briefly.
            event(new CashierSaleRecorded($transaction));

            return $transaction->fresh(['customer']);
        });

        if ($paymentGateway) {
            try {
                $paymentResponse = $this->paymentGatewayManager->createPayment($transaction, $paymentGateway, $paymentSetting);

                $transaction->update([
                    'payment_reference' => $paymentResponse['reference'] ?? null,
                    'payment_url' => $paymentResponse['payment_url'] ?? null,
                ]);
            } catch (PaymentGatewayException $exception) {
                return new CheckoutResult($transaction, $exception->getMessage());
            }
        }

        return new CheckoutResult($transaction);
    }
}
