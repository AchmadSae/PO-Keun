<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\PricingService;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QrOrderService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /**
     * Create a draft QR transaction for a table session (deferred stock commit, P3-04).
     *
     * Prices and the total are computed here from the catalog (sell price + active standard/qty-break pricing
     * rules); nothing price-related is taken from the client. Optionally creates the gateway payment.
     *
     * @param  array{items: array<int, array{product_id: int, qty: int}>, customer_id?: int|null, payment_method: string}  $payload
     */
    public function createDraftTransactionFromCart(array $payload, ?PaymentGatewayManager $paymentGatewayManager = null, ?TableSession $session = null): Transaction
    {
        // ADR-0004: the order is placed in the outlet of the table (current outlet when there is none).
        $table = $session?->table;
        $outletId = $table?->outlet_id ?? $this->currentOutlet->idOrDefault();

        // Same product sent twice counts as one line with the summed quantity.
        $quantities = [];
        foreach ($payload['items'] as $item) {
            $quantities[(int) $item['product_id']] = ($quantities[(int) $item['product_id']] ?? 0) + (int) $item['qty'];
        }

        $transaction = DB::transaction(function () use ($quantities, $payload, $outletId, $session, $table) {
            $products = Product::query()->whereIn('id', array_keys($quantities))->get()->keyBy('id');

            // Only products the outlet sells can be ordered there.
            $unavailable = $products->reject(fn (Product $product) => $product->isAvailableAt($outletId));
            if ($unavailable->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Produk tidak dijual di outlet ini: '.$unavailable->pluck('title')->implode(', ')]);
            }

            $rules = $this->pricingService->getActiveRules();
            $customer = isset($payload['customer_id']) ? Customer::find($payload['customer_id']) : null;

            $lines = [];
            foreach ($quantities as $productId => $qty) {
                $price = $this->pricingService->calculateProductPrice($products[$productId], $qty, $customer, $rules);
                $lines[] = [
                    'product_id' => $productId,
                    'qty' => $qty,
                    'base_unit_price' => (int) $price['base_unit_price'],
                    'unit_price' => (int) round($price['line_total'] / max(1, $qty)),
                    'price' => (int) $price['line_total'],
                    'discount_total' => (int) $price['line_discount_total'],
                    'pricing_rule_id' => data_get($price, 'pricing_rule.id'),
                    'pricing_rule_name' => data_get($price, 'pricing_rule.name'),
                    'pricing_rule_kind' => data_get($price, 'pricing_rule.kind'),
                ];
            }

            // origin and stock_committed are not mass-assignable (POS-005): create() would silently
            // drop them, saving a QR draft as a POS sale with its stock already marked committed.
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
                'grand_total' => array_sum(array_column($lines, 'price')),
                'payment_method' => $payload['payment_method'],
                'payment_status' => 'pending',
                'origin' => 'qr',
                'stock_committed' => false,
            ])->save();

            foreach ($lines as $line) {
                $transaction->details()->create($line);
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
            $this->enqueue($transaction, $outletId);

            return $transaction;
        });

        // If a gateway is requested and manager provided, create the payment
        $paymentMethod = $payload['payment_method'];
        if ($paymentMethod !== 'cash' && $paymentGatewayManager) {
            $paymentSetting = PaymentSetting::first();

            try {
                $response = $paymentGatewayManager->createPayment($transaction, $paymentMethod, $paymentSetting);

                $transaction->update([
                    'payment_reference' => $response['reference'] ?? null,
                    'payment_url' => $response['payment_url'] ?? ($response['invoice_url'] ?? null),
                ]);
            } catch (\Throwable $e) {
                // Log and continue; frontend will handle errors
            }
        }

        return $transaction->fresh('details');
    }

    /** Next queue number of the outlet for today; the outlet row is locked so numbers are not reused. */
    private function enqueue(Transaction $transaction, int $outletId): FnbOrderQueue
    {
        DB::table('outlets')->where('id', $outletId)->lockForUpdate()->first();
        $today = now()->toDateString();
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
        ]);
    }
}
