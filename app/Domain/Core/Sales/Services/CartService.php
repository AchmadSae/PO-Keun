<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Domain\Shared\Sales\LineExtras;
use App\Domain\Shared\Sales\OrderContext;
use App\Support\Api\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The cart of one cashier at the current outlet (moved from TransactionController, P7-06.3).
 * Every method takes the cashier's id and only sees that cashier's lines. A refused action
 * throws an ApiException: /api/v1 renders its code, the Inertia controller shows its message.
 */
class CartService
{
    public function __construct(
        private readonly CartPricingService $cartPricing,
        private readonly PosCatalogService $posCatalog,
        private readonly CurrentOutlet $currentOutlet,
        private readonly CapabilityChecker $capabilities,
        private readonly VariantLookup $variantLookup,
        private readonly UnitLookup $unitLookup,
        private readonly LineExtras $lineExtras,
        private readonly OrderContext $orderContext
    ) {}

    /**
     * Lines of the cart being rung up, newest first. Preview and checkout both price these, in
     * this order, so both reach the same total.
     */
    public function activeLines(int $cashierId): Collection
    {
        return Cart::with('product.category')
            ->where('cashier_id', $cashierId)
            ->active()
            ->latest()
            ->latest('id')
            ->get();
    }

    /** Adds the variant ("Merah / L") and unit ("Dus") names, and the modifiers and note (P7-07.2), shown with a line. */
    public function label(Collection $lines): Collection
    {
        $extras = $this->lineExtras->forCartLines($lines->pluck('qty', 'id')->all());

        return $lines->each(function (Cart $cart) use ($extras) {
            $cart->setAttribute('extras', $extras[$cart->id]);

            if ($cart->product_variant_id) {
                $variant = $this->variantLookup->get($cart->product_variant_id, null);
                $cart->setAttribute('variant_label', $variant['variant_label'] ?? null);
            }

            if ($cart->product_unit_id) {
                $unit = $this->unitLookup->get($cart->product_unit_id);
                $cart->setAttribute('unit_label', $unit['name'] ?? null);
            }
        });
    }

    /** Total of labelled lines before promo, modifiers included. */
    public function total(Collection $lines): int
    {
        return (int) $lines->sum(fn (Cart $cart) => (int) $cart->price + $cart->extras['modifier_total']);
    }

    /** Order type and table of the active cart (P7-07.2); null when nothing is chosen. */
    public function order(int $cashierId): ?array
    {
        return $this->orderContext->current($cashierId);
    }

    public function chooseOrder(int $cashierId, ?string $orderType, ?int $tableId): void
    {
        $this->orderContext->choose($cashierId, $orderType, $tableId);
    }

    /**
     * Checkout preview of the active cart. $options: customer_id, customer_voucher_id, discount, shipping_cost, redeem_points.
     *
     * @scramble-return array{
     *     items: list<array{
     *         cart_id: int, product_id: int, product_title: string, qty: int, base_unit_price: int, effective_unit_price: int,
     *         line_base_total: int, line_total: int, line_discount_total: int, modifier_total: int,
     *         pricing_rule: array{id: int, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}|null,
     *         pricing_group_key: string|null, pricing_group_label: string|null,
     *         applied_rules: list<array{id: int, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}>,
     *     }>,
     *     applied_groups: list<array{
     *         key: string, label: string, rule: array{id: int, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}, discount_total: int,
     *         participants: list<array{cart_id: int, product_id: int, product_title: string, quantity: int, base_total: int, discount_total: int}>,
     *     }>,
     *     consumed_quantities: array<string, int>,
     *     unmatched_items: array<string, int>,
     *     summary: array{
     *         base_subtotal: int, promo_discount_total: int, modifier_total: int, subtotal_after_promo: int, voucher_discount_total: int, loyalty_discount_total: int,
     *         manual_discount_total: int, shipping_cost: int, grand_total: int, available_loyalty_points: int, requested_redeem_points: int,
     *         applied_redeem_points: int, points_value: int, points_earned_preview: int,
     *     },
     *     customer: array{id: int, is_loyalty_member: bool, member_code: string|null, loyalty_tier: string|null, loyalty_points: int}|null,
     *     voucher: array{id: int, code: string, name: string, discount_type: string, discount_value: float, minimum_order: int, expires_at: string|null, starts_at: string|null, used_at: string|null, status: string}|null,
     *     eligible_vouchers: list<array{id: int, code: string, name: string, discount_type: string, discount_value: float, minimum_order: int, expires_at: string|null, starts_at: string|null, used_at: string|null, status: string}>,
     *     settings: array{enable_earn: bool, enable_redeem: bool, earn_rate_amount: int, redeem_point_value: int, tiers: list<array{key: string, label: string, minimum_total_spent: int}>},
     * }
     */
    public function preview(int $cashierId, array $options = []): array
    {
        $customer = $this->cartPricing->findCustomer(isset($options['customer_id']) ? (int) $options['customer_id'] : null);
        $voucher = $this->cartPricing->findVoucher(isset($options['customer_voucher_id']) ? (int) $options['customer_voucher_id'] : null);

        [, $checkoutPreview] = $this->cartPricing->preview($this->activeLines($cashierId), $customer, [
            'manual_discount' => (int) ($options['discount'] ?? 0),
            'shipping_cost' => (int) ($options['shipping_cost'] ?? 0),
            'redeem_points' => (int) ($options['redeem_points'] ?? 0),
            'voucher' => $voucher,
        ]);

        return $checkoutPreview;
    }

    /**
     * Only the product, quantity, modifier ids and note come from the client; prices are the server's (P3-11).
     * $modifierIds null: the screen cannot pick modifiers (dashboard), so a required group is not asked for.
     *
     * @param  array<int, int>|null  $modifierIds
     */
    public function add(int $cashierId, int $productId, int $qty, ?int $variantId = null, ?int $unitId = null, ?array $modifierIds = null, ?string $note = null): Cart
    {
        $product = $this->posCatalog->product($productId) ?? throw $this->unavailable('Produk tidak ditemukan.');
        $outletId = $this->currentOutlet->id();

        if ($variantId && $unitId) {
            throw $this->unavailable('Varian dan satuan jual tidak bisa dipilih bersamaan.');
        }

        if ($variantId) {
            // P5-01: a variant carries its own stock/price; the parent product's are not used for selling.
            $variant = $this->variantLookup->get($variantId, $outletId);

            if (! $variant || $variant['product_id'] !== $product->id) {
                throw $this->unavailable('Varian tidak ditemukan.');
            }

            $available = (int) $variant['stock'];
            $unitPrice = $variant['sell_price'];
        } elseif ($unitId) {
            if (! $this->capabilities->allows('retail.uom.manage')) {
                throw $this->unavailable('Satuan jual tidak tersedia.');
            }

            $unit = $this->unitLookup->get($unitId);

            if (! $unit || $unit['product_id'] !== $product->id) {
                throw $this->unavailable('Satuan jual tidak ditemukan.');
            }

            // P5-02: qty is in the unit's own packaging; stock is the product's base-unit stock.
            $available = intdiv($product->stockAt($outletId), max(1, (int) $unit['conversion_factor']));
            $unitPrice = $unit['sell_price'];
        } else {
            if (! $product->isAvailableAt($outletId)) {
                throw $this->unavailable('Produk tidak dijual di outlet ini.');
            }

            if ($this->posCatalog->soldPerVariant([$product->id]) !== []) {
                throw $this->unavailable('Produk ini dijual per varian. Pindai atau cari kode variannya.');
            }

            $available = $product->stockAt($outletId);
            $unitPrice = $product->priceAt($outletId);
        }

        $this->ensureStock($available, $qty);
        $selection = $this->lineExtras->select($product->id, $modifierIds ?? [], $note, requireMinimum: $modifierIds !== null);

        // One line per product, variant, unit, modifier choice and note. Only the active cart: a held cart that holds the
        // same product keeps its own line.
        $lines = Cart::where('cashier_id', $cashierId)
            ->active()
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variantId)
            ->where('product_unit_id', $unitId)
            ->orderBy('id')
            ->get();
        $cart = $lines->find($this->lineExtras->matching($lines->modelKeys(), $selection));

        if ($cart) {
            $cart->increment('qty', $qty);
            $cart->price = $unitPrice * $cart->qty;
            $cart->save();

            return $cart;
        }

        return DB::transaction(function () use ($cashierId, $product, $variantId, $unitId, $qty, $unitPrice, $selection) {
            $cart = Cart::create([
                'cashier_id' => $cashierId,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'product_unit_id' => $unitId,
                'qty' => $qty,
                'price' => $unitPrice * $qty,
            ]);
            $this->lineExtras->attach($cart->id, $selection);

            return $cart;
        });
    }

    public function updateQty(int $cashierId, int $cartId, int $qty): Cart
    {
        $cart = $this->line($cashierId, $cartId);
        $outletId = $this->currentOutlet->id();

        if ($cart->product_variant_id) {
            $variant = $this->variantLookup->get($cart->product_variant_id, $outletId);
            $available = $variant['stock'] ?? 0;
            $unitPrice = $variant['sell_price'] ?? 0;
        } elseif ($cart->product_unit_id) {
            $unit = $this->unitLookup->get($cart->product_unit_id);
            $available = intdiv($cart->product->stockAt($outletId), max(1, (int) ($unit['conversion_factor'] ?? 1)));
            $unitPrice = $unit['sell_price'] ?? 0;
        } else {
            $available = $cart->product->stockAt($outletId);
            $unitPrice = $cart->product->priceAt($outletId);
        }

        $this->ensureStock($available, $qty);
        $cart->update(['qty' => $qty, 'price' => $unitPrice * $qty]);

        return $cart;
    }

    public function remove(int $cashierId, int $cartId): void
    {
        $this->line($cashierId, $cartId)->delete();
    }

    /** Parks the active cart. @return array{hold_id: string, label: string} */
    public function hold(int $cashierId, ?string $label): array
    {
        $holdId = 'HOLD-'.strtoupper(uniqid());
        $label = $label ?: 'Transaksi '.now()->format('H:i');

        DB::transaction(function () use ($cashierId, $holdId, $label) {
            $held = Cart::where('cashier_id', $cashierId)
                ->active()
                ->update(['hold_id' => $holdId, 'hold_label' => $label, 'held_at' => now()]);

            if ($held === 0) {
                throw new ApiException(422, 'cart_empty', 'Keranjang kosong, tidak ada yang bisa ditahan');
            }

            $this->orderContext->hold($cashierId, $holdId);
        });

        return ['hold_id' => $holdId, 'label' => $label];
    }

    /** Labelled lines of the held carts, grouped by hold id. */
    public function held(int $cashierId): Collection
    {
        return $this->label(Cart::with('product:id,title,sell_price,image')
            ->where('cashier_id', $cashierId)
            ->held()
            ->get())
            ->groupBy('hold_id');
    }

    /** @return array<string, array> hold id => order type and table */
    public function heldOrders(int $cashierId): array
    {
        return $this->orderContext->held($cashierId);
    }

    public function resume(int $cashierId, string $holdId): void
    {
        if (Cart::where('cashier_id', $cashierId)->active()->exists()) {
            throw new ApiException(422, 'active_cart_exists', 'Selesaikan atau tahan transaksi aktif terlebih dahulu');
        }

        DB::transaction(function () use ($cashierId, $holdId) {
            $resumed = Cart::where('cashier_id', $cashierId)
                ->forHold($holdId)
                ->update(['hold_id' => null, 'hold_label' => null, 'held_at' => null]);

            $this->ensureHoldFound($resumed);
            $this->orderContext->resume($cashierId, $holdId);
        });
    }

    public function clearHold(int $cashierId, string $holdId): void
    {
        $this->ensureHoldFound(Cart::where('cashier_id', $cashierId)->forHold($holdId)->delete());
        $this->orderContext->forget($cashierId, $holdId);
    }

    /** P3-12: another cashier's line answers the same as a missing one. */
    private function line(int $cashierId, int $cartId): Cart
    {
        return Cart::with('product')->whereKey($cartId)->where('cashier_id', $cashierId)->first()
            ?? throw new ApiException(404, 'not_found', 'Item keranjang tidak ditemukan');
    }

    private function ensureStock(int $available, int $qty): void
    {
        if ($available < $qty) {
            throw new ApiException(422, 'insufficient_stock', 'Stok tidak mencukupi. Tersedia: '.$available);
        }
    }

    private function ensureHoldFound(int $lines): void
    {
        if ($lines === 0) {
            throw new ApiException(404, 'not_found', 'Transaksi ditahan tidak ditemukan');
        }
    }

    private function unavailable(string $message): ApiException
    {
        return new ApiException(422, 'product_unavailable', $message);
    }
}
