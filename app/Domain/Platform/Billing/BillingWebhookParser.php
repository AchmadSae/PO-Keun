<?php

namespace App\Domain\Platform\Billing;

use Illuminate\Http\Request;

/**
 * Verifies a provider notification and turns it into a BillingNotification (P6-02).
 * Platform credentials (config/services.php, *.billing_*) are separate from every tenant's PaymentSetting:
 * this is the platform's own account, not a merchant's.
 */
class BillingWebhookParser
{
    /** @throws InvalidBillingWebhook */
    public function midtrans(Request $request): BillingNotification
    {
        $serverKey = config('services.midtrans.billing_server_key');

        if (blank($serverKey)) {
            throw InvalidBillingWebhook::notConfigured('midtrans');
        }

        $orderId = $request->input('order_id');
        $statusCode = $request->input('status_code');
        $grossAmount = $request->input('gross_amount');
        $signature = $request->input('signature_key');
        $transactionStatus = $request->input('transaction_status');

        if (! is_string($signature) || ! is_scalar($orderId) || ! is_scalar($statusCode) || ! is_scalar($grossAmount)) {
            throw InvalidBillingWebhook::badSignature();
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        if (! hash_equals($expected, $signature)) {
            throw InvalidBillingWebhook::badSignature();
        }

        if (blank($orderId) || ! is_string($transactionStatus) || $transactionStatus === '') {
            throw InvalidBillingWebhook::badPayload();
        }

        $transactionId = $request->input('transaction_id');
        $reference = is_scalar($transactionId) && $transactionId !== '' ? (string) $transactionId : null;

        return new BillingNotification(
            provider: 'midtrans',
            eventId: ($reference ?? $orderId.'|'.$statusCode).':'.$transactionStatus,
            invoiceNumber: (string) $orderId,
            providerStatus: $transactionStatus,
            status: $this->midtransStatus($transactionStatus, $request->input('fraud_status')),
            amount: is_numeric($grossAmount) ? (int) round((float) $grossAmount) : null,
            providerRef: $reference,
            payload: $request->except(['signature_key']),
        );
    }

    /** @throws InvalidBillingWebhook */
    public function xendit(Request $request): BillingNotification
    {
        $expected = config('services.xendit.billing_callback_token');

        if (blank($expected)) {
            throw InvalidBillingWebhook::notConfigured('xendit');
        }

        $token = $request->header('X-CALLBACK-TOKEN');

        if (! is_string($token) || ! hash_equals((string) $expected, $token)) {
            throw InvalidBillingWebhook::badSignature();
        }

        $externalId = $request->input('external_id');
        $status = $request->input('status');
        $id = $request->input('id');

        if (! is_string($externalId) || ! is_string($status) || ! is_string($id) || $externalId === '' || $status === '' || $id === '') {
            throw InvalidBillingWebhook::badPayload();
        }

        $amount = $request->input('paid_amount', $request->input('amount'));

        return new BillingNotification(
            provider: 'xendit',
            eventId: $id.':'.strtoupper($status),
            invoiceNumber: $externalId,
            providerStatus: strtoupper($status),
            status: $this->xenditStatus($status),
            amount: is_numeric($amount) ? (int) round((float) $amount) : null,
            providerRef: $id,
            payload: $request->all(),
        );
    }

    private function midtransStatus(string $transactionStatus, mixed $fraudStatus): string
    {
        if (in_array($fraudStatus, ['challenge', 'deny'], true)) {
            return 'failed';
        }

        return match ($transactionStatus) {
            'capture', 'settlement' => 'paid',
            'deny', 'cancel', 'expire' => 'failed',
            default => 'pending',
        };
    }

    private function xenditStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'PAID', 'SETTLED' => 'paid',
            'EXPIRED', 'FAILED' => 'failed',
            default => 'pending',
        };
    }
}
