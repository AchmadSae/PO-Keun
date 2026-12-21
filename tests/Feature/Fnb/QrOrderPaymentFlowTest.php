<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\QueueNumberFormatter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-03 (#36): the full QR order → pay → stock → receipt path, end to end through the real
 * HTTP endpoints (not the services directly). Midtrans is the gateway that must pass this
 * end-to-end test (Ahmad, this session); Xendit is implemented and covered too.
 */
class QrOrderPaymentFlowTest extends TestCase
{
    private const STOCK = 20;

    private const PRICE = 25000;

    public function test_midtrans_qr_order_end_to_end_to_paid_receipt(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'midtrans',
            'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key',
            'midtrans_client_key' => 'client-key',
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'order_id' => 'TRX-MIDTRANS',
                'redirect_url' => 'https://pay.midtrans.test/invoice',
                'token' => 'snap-token',
            ], 200),
        ]);

        $product = $this->product(self::PRICE);
        $sessionUuid = $this->openSession();

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payment_method' => 'midtrans',
        ])->assertOk();

        $checkout->assertJsonPath('data.grand_total', 2 * self::PRICE)
            ->assertJsonPath('data.payment_url', 'https://pay.midtrans.test/invoice');

        $statusUrl = $checkout->json('data.status_url');
        $this->assertNotNull($statusUrl);
        $token = Str::afterLast(rtrim($statusUrl, '/'), '/');

        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->sole();
        $this->assertSame($token, $transaction->public_receipt_token);
        $this->assertSame('https://pay.midtrans.test/invoice', $transaction->payment_url);
        $this->assertSame('pending', $transaction->payment_status);

        // Opaque token, not the sequential id: the public status/receipt link cannot be guessed.
        $this->getJson("/api/order-status/{$transaction->id}")->assertNotFound();

        // Status page while waiting for payment: the payment link is offered.
        $pending = $this->getJson("/api/order-status/{$token}")->assertOk();
        $pending->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('data.payment_url', 'https://pay.midtrans.test/invoice')
            ->assertJsonPath('data.items.0.qty', 2);

        // Midtrans notifies `settlement`: stock commits and the receipt becomes available.
        $this->notifyMidtransPaid($transaction);
        // A second, duplicate delivery of the same notification changes nothing further (P3-05).
        $this->notifyMidtransPaid($transaction);

        $this->assertSame('paid', $transaction->fresh()->payment_status);
        $this->assertTrue((bool) $transaction->fresh()->stock_committed);
        $this->assertSame(self::STOCK - 2, (int) $product->fresh()->stock);

        $receipt = $this->getJson("/api/order-status/{$token}")->assertOk();
        $receipt->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payment_url', null)
            ->assertJsonPath('data.grand_total', 2 * self::PRICE)
            ->assertJsonPath('data.items.0.product_title', $product->title)
            ->assertJsonPath('data.outlet.name', fn ($name) => filled($name));

        $queue = FnbOrderQueue::where('transaction_id', $transaction->id)->sole();
        // P4-04: the customer-facing number is formatted ("INV-001"), not the raw integer.
        $receipt->assertJsonPath('data.queue_number', app(QueueNumberFormatter::class)->format($queue->queue_number));
    }

    public function test_xendit_qr_order_end_to_end_to_paid(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'xendit',
            'xendit_enabled' => true,
            'xendit_secret_key' => 'xendit-secret',
            'xendit_public_key' => 'xendit-public',
            'xendit_callback_token' => 'callback-token',
        ]);

        Http::fake([
            'https://api.xendit.co/*' => Http::response([
                'id' => 'xnd-invoice-1',
                'invoice_url' => 'https://pay.xendit.test/invoice',
            ], 200),
        ]);

        $product = $this->product(self::PRICE);
        $sessionUuid = $this->openSession();

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'xendit',
        ])->assertOk();

        $checkout->assertJsonPath('data.payment_url', 'https://pay.xendit.test/invoice');
        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->sole();

        $this->withHeader('X-CALLBACK-TOKEN', 'callback-token')
            ->postJson(route('webhooks.xendit'), [
                'external_id' => $transaction->invoice,
                'status' => 'PAID',
                'id' => 'xnd-invoice-1',
            ])->assertOk();

        $this->assertSame('paid', $transaction->fresh()->payment_status);
        $this->assertTrue((bool) $transaction->fresh()->stock_committed);
        $this->assertSame(self::STOCK - 1, (int) $product->fresh()->stock);
    }

    public function test_failed_webhook_does_not_touch_stock_or_paid_status(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'midtrans',
            'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key',
            'midtrans_client_key' => 'client-key',
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'order_id' => 'TRX-MIDTRANS', 'redirect_url' => 'https://pay.midtrans.test/invoice', 'token' => 'snap-token',
            ], 200),
        ]);

        $product = $this->product(self::PRICE);
        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'midtrans',
        ])->assertOk();
        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->sole();

        $payload = [
            'order_id' => $transaction->invoice, 'status_code' => '200', 'gross_amount' => (string) self::PRICE,
            'transaction_status' => 'expire', 'transaction_id' => 'mt-expired',
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'server-key');
        $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

        $this->assertSame('failed', $transaction->fresh()->payment_status);
        $this->assertFalse((bool) $transaction->fresh()->stock_committed);
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);
    }

    public function test_checkout_rolls_back_when_the_gateway_is_unreachable(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'midtrans',
            'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key',
            'midtrans_client_key' => 'client-key',
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response(['status_message' => 'down'], 500),
        ]);

        $product = $this->product(self::PRICE);
        $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'midtrans',
        ])->assertStatus(502);

        // No orphan order, queue entry or stock change is left behind by the failed checkout.
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, FnbOrderQueue::count());
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);
    }

    private function notifyMidtransPaid(Transaction $transaction): void
    {
        $payload = [
            'order_id' => $transaction->invoice, 'status_code' => '200', 'gross_amount' => (string) $transaction->grand_total,
            'transaction_status' => 'settlement', 'transaction_id' => 'mt-'.$transaction->invoice,
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'server-key');

        $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();
    }

    private function openSession(): string
    {
        $table = Table::create([
            'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        return $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()
            ->json('data.session.session_uuid');
    }

    private function product(int $sellPrice): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR Bayar'], ['description' => 'Menu QR Bayar', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QRP-'.Str::upper(Str::random(10)), 'sku' => 'QRP-'.Str::upper(Str::random(10)),
            'title' => 'Menu Bayar '.$sellPrice, 'description' => 'Menu QR', 'buy_price' => (int) ($sellPrice * 0.6),
            'sell_price' => $sellPrice, 'stock' => self::STOCK,
        ]);
    }
}
