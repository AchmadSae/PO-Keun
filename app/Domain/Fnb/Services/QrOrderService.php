<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\PricingService;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Fnb\Models\TransactionDetailModifier;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QrOrderService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly CurrentOutlet $currentOutlet,
        private readonly ModifierGroupService $modifierGroupService
    ) {}

    /**
     * Create a draft QR transaction for a table session (deferred stock commit, P3-04).
     *
     * Prices and the total are computed here from the catalog (sell price + active standard/qty-break pricing
     * rules); nothing price-related is taken from the client. Optionally creates the gateway payment.
     *
     * @param  array{items: array<int, array{product_id: int, qty: int, modifier_ids?: array<int, int>}>, customer_id?: int|null, payment_method: string, pickup_at?: string|null}  $payload
     */
    public function createDraftTransactionFromCart(array $payload, ?PaymentGatewayManager $paymentGatewayManager = null, ?TableSession $session = null): Transaction
    {
        // ADR-0004: the order is placed in the outlet of the table (current outlet when there is none).
        $table = $session?->table;
        $outletId = $table?->outlet_id ?? $this->currentOutlet->idOrDefault();

        // Same product and the same modifier choice sent twice counts as one line with the
        // summed quantity (P4-02); a different modifier choice is a separate line.
        $quantities = [];
        foreach ($payload['items'] as $item) {
            $modifierIds = collect($item['modifier_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            $key = $item['product_id'].'|'.implode(',', $modifierIds);
            $quantities[$key] ??= ['product_id' => (int) $item['product_id'], 'qty' => 0, 'modifier_ids' => $modifierIds];
            $quantities[$key]['qty'] += (int) $item['qty'];
        }

        $transaction = DB::transaction(function () use ($quantities, $payload, $outletId, $session, $table, $paymentGatewayManager) {
            // P4-04: lock the outlet row before anything else in this transaction so much as
            // reads or references it. Every insert below (transactions.outlet_id, the F&B
            // snapshot, the queue row) takes its own implicit FK lock on this same outlet row;
            // locking it any later here would race that implicit lock and could deadlock two
            // concurrent orders against each other (each holding the other's weaker lock while
            // waiting to upgrade it for `enqueue()`).
            DB::table('outlets')->where('id', $outletId)->lockForUpdate()->first();

            $productIds = collect($quantities)->pluck('product_id')->unique();
            $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

            // Only products the outlet sells can be ordered there.
            $unavailable = $products->reject(fn (Product $product) => $product->isAvailableAt($outletId));
            if ($unavailable->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Produk tidak dijual di outlet ini: '.$unavailable->pluck('title')->implode(', ')]);
            }

            $rules = $this->pricingService->getActiveRules();
            $customer = isset($payload['customer_id']) ? Customer::find($payload['customer_id']) : null;

            $lines = [];
            $modifierGrandTotal = 0;
            foreach ($quantities as $line) {
                $product = $products[$line['product_id']];
                $qty = $line['qty'];
                $price = $this->pricingService->calculateProductPrice($product, $qty, $customer, $rules);

                // P4-02: modifier price deltas come only from the catalog, the client's
                // modifier_ids are only ever looked up against it, never trusted for price.
                $modifiers = $this->modifierGroupService->validateSelection($product, $line['modifier_ids']);
                $lineModifierTotal = (int) $modifiers->sum('price_delta') * $qty;
                $modifierGrandTotal += $lineModifierTotal;

                $lines[] = [
                    'detail' => [
                        'product_id' => $product->id,
                        'qty' => $qty,
                        'base_unit_price' => (int) $price['base_unit_price'],
                        'unit_price' => (int) round($price['line_total'] / max(1, $qty)),
                        'price' => (int) $price['line_total'],
                        'discount_total' => (int) $price['line_discount_total'],
                        'pricing_rule_id' => data_get($price, 'pricing_rule.id'),
                        'pricing_rule_name' => data_get($price, 'pricing_rule.name'),
                        'pricing_rule_kind' => data_get($price, 'pricing_rule.kind'),
                    ],
                    'modifiers' => $modifiers,
                ];
            }

            // origin, stock_committed and public_receipt_token are not mass-assignable (POS-005):
            // create() would silently drop them, saving a QR draft as a POS sale with its stock
            // already committed, or leaving the public receipt token empty.
            $transaction = new Transaction;
            $transaction->forceFill([
                'cashier_id' => null,
                'cashier_shift_id' => null,
                'outlet_id' => $outletId,
                'customer_id' => $payload['customer_id'] ?? null,
                'invoice' => 'QR-'.Str::upper(Str::random(8)),
                'cash' => 0,
                'change' => 0,
                'discount' => 0,
                'shipping_cost' => 0,
                // P4-02: grand total = product lines + modifier selections (reconciliation).
                'grand_total' => array_sum(array_column(array_column($lines, 'detail'), 'price')) + $modifierGrandTotal,
                'payment_method' => $payload['payment_method'],
                'payment_status' => 'pending',
                'origin' => 'qr',
                'stock_committed' => false,
                // P4-03: the customer's order-status/receipt link uses this opaque token, never
                // the database id or the invoice (which other staff can read on screen).
                'public_receipt_token' => Str::random(40),
            ])->save();

            foreach ($lines as $line) {
                $detail = $transaction->details()->create($line['detail']);

                foreach ($line['modifiers'] as $modifier) {
                    TransactionDetailModifier::create([
                        'transaction_detail_id' => $detail->id,
                        'modifier_group_id' => $modifier->modifier_group_id,
                        'modifier_id' => $modifier->id,
                        'group_name' => $modifier->modifierGroup->name,
                        'modifier_name' => $modifier->name,
                        'price_delta' => (int) $modifier->price_delta,
                        'qty' => $detail->qty,
                    ]);
                }
            }

            // ADR-0005: F&B facts live in typed child records of the transaction, not in Core.
            if ($session !== null) {
                FnbTransactionSnapshot::create([
                    'transaction_id' => $transaction->id,
                    'outlet_id' => $outletId,
                    'table_id' => $table?->id,
                    'table_session_id' => $session->id,
                    'table_name' => (string) ($table?->name ?? '-'),
                    'display' => ['table_location' => $table?->location, 'session_uuid' => $session->session_uuid],
                ]);
            }
            // P4-06: a timezone-naive pickup_at from the customer means the tenant's own
            // wall-clock time (the restaurant's local time), not the server's/UTC's. Converted
            // to the app's own timezone right away: Eloquent's datetime cast formats a Carbon
            // instance for storage in whatever timezone it already carries, without converting
            // it first, so leaving it in the tenant's timezone here would silently store the
            // wrong instant (off by the tenant's UTC offset) once it round-trips through the DB.
            $pickupAt = isset($payload['pickup_at'])
                ? Carbon::parse($payload['pickup_at'], tenant('timezone') ?: config('app.timezone'))
                    ->setTimezone(config('app.timezone'))
                : null;
            $this->enqueue($transaction, $outletId, $pickupAt);

            // P4-03: the gateway payment is created in the same transaction as the order. A
            // gateway failure (misconfigured tenant, provider down) rolls the whole order back
            // instead of leaving a pending transaction with no way for the customer to pay.
            $paymentMethod = $payload['payment_method'];
            if ($paymentMethod !== 'cash' && $paymentGatewayManager) {
                $paymentSetting = PaymentSetting::first();
                if (! $paymentSetting) {
                    throw new PaymentGatewayException('Pembayaran online belum dikonfigurasi.');
                }
                $response = $paymentGatewayManager->createPayment($transaction, $paymentMethod, $paymentSetting);

                $transaction->update([
                    'payment_reference' => $response['reference'] ?? null,
                    'payment_url' => $response['payment_url'] ?? ($response['invoice_url'] ?? null),
                ]);
            }

            return $transaction;
        });

        return $transaction->fresh('details');
    }

    /**
     * Next queue number of the outlet for today. The outlet row is already locked for this
     * transaction (see the top of createDraftTransactionFromCart), so numbers are not reused.
     *
     * P4-06: a pre-order still gets its number and row now (today's numbering stays simple
     * and atomic), it just carries a future pickup_at; the kitchen and queue-display screens
     * (KitchenQueueService, QueueDisplayService) filter it out until that time arrives.
     */
    private function enqueue(Transaction $transaction, int $outletId, ?Carbon $pickupAt = null): FnbOrderQueue
    {
        // P4-04: the day the queue resets on is the tenant's own calendar day, not the server's.
        $today = now(tenant('timezone') ?: config('app.timezone'))->toDateString();
        $next = (int) FnbOrderQueue::withoutOutletScope()
            ->where('outlet_id', $outletId)
            ->whereDate('queue_date', $today)
            ->max('queue_number') + 1;

        return FnbOrderQueue::create([
            'transaction_id' => $transaction->id,
            'outlet_id' => $outletId,
            'queue_date' => $today,
            'queue_number' => $next,
            'status' => 'queued',
            'pickup_at' => $pickupAt,
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    public function onlineGateways(): array
    {
        $setting = PaymentSetting::first();

        if (! $setting) {
            return [];
        }

        return collect($setting->enabledGateways())
            ->whereIn('value', [PaymentSetting::GATEWAY_MIDTRANS, PaymentSetting::GATEWAY_XENDIT])
            ->map(fn (array $gateway) => ['value' => $gateway['value'], 'label' => $gateway['label']])
            ->values()
            ->all();
    }
}
