<?php

namespace App\Domain\Core\Payment\Services;

use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Support\Facades\Http;

class XenditGateway
{
    public function createInvoice(Transaction $transaction, array $config): array
    {
        if (! ($config['enabled'] ?? false)) {
            throw new PaymentGatewayException('Xendit tidak aktif atau belum dikonfigurasi.');
        }

        $customer = $transaction->customer;

        $response = Http::withBasicAuth($config['secret_key'], '')
            ->post('https://api.xendit.co/v2/invoices', [
                'external_id' => $transaction->invoice,
                'amount' => (int) $transaction->grand_total,
                'description' => 'Pembayaran transaksi #'.$transaction->invoice,
                'customer' => [
                    'given_names' => optional($customer)->name ?? 'Customer',
                    'email' => optional($customer)->email ?? config('mail.from.address'),
                    'mobile_number' => optional($customer)->no_telp,
                ],
                // P4-03: a QR order has no logged-in customer, so it returns to the public
                // order-status page instead of the dashboard print view (which would require login).
                'success_redirect_url' => $transaction->origin === 'qr'
                    ? route('fnb.order.status', $transaction->public_receipt_token)
                    : route('transactions.print', $transaction->invoice),
            ]);

        if ($response->failed()) {
            throw new PaymentGatewayException(
                'Xendit error: '.$response->json('message', $response->body())
            );
        }

        return [
            'reference' => $response->json('id'),
            'payment_url' => $response->json('invoice_url'),
            'raw' => $response->json(),
        ];
    }
}
