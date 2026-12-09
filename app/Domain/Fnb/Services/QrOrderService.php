<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Support\Str;

class QrOrderService
{
    /**
     * Create a draft transaction for a table session (deferred stock commit)
     * Optionally create payment via PaymentGatewayManager when a non-cash gateway is selected.
     */
    public function createDraftTransactionFromCart(array $payload, ?PaymentGatewayManager $paymentGatewayManager = null): Transaction
    {
        $invoice = 'QR-'.Str::upper(Str::random(8));

        // origin and stock_committed are not mass-assignable (POS-005): create() would silently
        // drop them, saving a QR draft as a POS sale with its stock already marked committed.
        $transaction = new Transaction;
        $transaction->forceFill([
            'cashier_id' => null,
            'cashier_shift_id' => null,
            'customer_id' => $payload['customer_id'] ?? null,
            'invoice' => $invoice,
            'cash' => 0,
            'change' => 0,
            'discount' => $payload['discount'] ?? 0,
            'grand_total' => $payload['grand_total'] ?? 0,
            'payment_method' => $payload['payment_method'] ?? 'midtrans',
            'payment_status' => 'pending',
            'origin' => 'qr',
            'stock_committed' => false,
        ])->save();

        // If a gateway is requested and manager provided, create the payment
        $paymentMethod = $payload['payment_method'] ?? null;
        if ($paymentMethod && $paymentMethod !== 'cash' && $paymentGatewayManager) {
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

        return $transaction->fresh();
    }
}
