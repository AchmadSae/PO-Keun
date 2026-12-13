<?php

namespace Tests\Feature\Core\Payment;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Events\TransactionPaid;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * P3-05 (#18): webhooks commit stock only when a payment becomes paid, exactly once, and a paid
 * transaction is never downgraded by a late notification. Both providers.
 */
class PaymentWebhookStockCommitTest extends TestCase
{
    private const STOCK = 20;

    private const QTY = 3;

    private const PRICE = 50000;

    public static function notPaidStatuses(): array
    {
        return [
            'midtrans pending' => ['midtrans', 'pending', 'pending'],
            'midtrans deny' => ['midtrans', 'deny', 'failed'],
            'midtrans expire' => ['midtrans', 'expire', 'failed'],
            'midtrans cancel' => ['midtrans', 'cancel', 'failed'],
            'xendit pending' => ['xendit', 'PENDING', 'pending'],
            'xendit expired' => ['xendit', 'EXPIRED', 'failed'],
            'xendit failed' => ['xendit', 'FAILED', 'failed'],
        ];
    }

    #[DataProvider('notPaidStatuses')]
    public function test_not_paid_notification_never_commits_stock(string $provider, string $providerStatus, string $expected): void
    {
        Event::fake([TransactionPaid::class]);
        [$transaction, $product] = $this->qrOrder($provider);

        $this->notify($provider, $transaction, $providerStatus)->assertOk();

        $this->assertSame($expected, $transaction->fresh()->payment_status);
        Event::assertNotDispatched(TransactionPaid::class);
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);
        $this->assertFalse((bool) $transaction->fresh()->stock_committed);
    }

    #[DataProvider('providers')]
    public function test_repeated_paid_notification_commits_stock_once(string $provider, string $paidStatus): void
    {
        [$transaction, $product] = $this->qrOrder($provider);

        $this->notify($provider, $transaction, $paidStatus)->assertOk();
        $this->notify($provider, $transaction, $paidStatus)->assertOk();

        $this->assertSame('paid', $transaction->fresh()->payment_status);
        $this->assertTrue((bool) $transaction->fresh()->stock_committed);
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);
    }

    #[DataProvider('providers')]
    public function test_repeated_paid_notification_fires_transaction_paid_once(string $provider, string $paidStatus): void
    {
        Event::fake([TransactionPaid::class]);
        [$transaction] = $this->qrOrder($provider);

        $this->notify($provider, $transaction, $paidStatus)->assertOk();
        $this->notify($provider, $transaction, $paidStatus)->assertOk();

        Event::assertDispatchedTimes(TransactionPaid::class, 1);
    }

    #[DataProvider('providers')]
    public function test_late_failure_does_not_downgrade_a_paid_transaction(string $provider, string $paidStatus): void
    {
        [$transaction, $product] = $this->qrOrder($provider);

        $this->notify($provider, $transaction, $paidStatus)->assertOk();
        $this->notify($provider, $transaction, $provider === 'midtrans' ? 'expire' : 'EXPIRED')->assertOk();

        $this->assertSame('paid', $transaction->fresh()->payment_status);
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);
    }

    #[DataProvider('providers')]
    public function test_pending_then_paid_commits_stock_on_the_paid_notification(string $provider, string $paidStatus): void
    {
        [$transaction, $product] = $this->qrOrder($provider);

        $this->notify($provider, $transaction, $provider === 'midtrans' ? 'pending' : 'PENDING')->assertOk();
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);

        $this->notify($provider, $transaction, $paidStatus)->assertOk();
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);
    }

    public static function providers(): array
    {
        return [
            'midtrans' => ['midtrans', 'settlement'],
            'xendit' => ['xendit', 'PAID'],
        ];
    }

    /** @return array{0: Transaction, 1: Product} */
    private function qrOrder(string $provider): array
    {
        PaymentSetting::create([
            'default_gateway' => $provider,
            'midtrans_enabled' => $provider === 'midtrans',
            'midtrans_server_key' => 'server-key',
            'midtrans_client_key' => 'client-key',
            'xendit_enabled' => $provider === 'xendit',
            'xendit_secret_key' => 'xendit-secret',
            'xendit_public_key' => 'xendit-public',
            'xendit_callback_token' => 'callback-token',
        ]);

        $category = Category::create(['name' => 'Webhook', 'description' => 'Webhook', 'image' => 'category.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'WH-'.Str::upper(Str::random(8)), 'sku' => 'WH-'.Str::upper(Str::random(8)),
            'title' => 'Produk Webhook', 'description' => 'Webhook', 'buy_price' => 30000, 'sell_price' => self::PRICE, 'stock' => self::STOCK,
        ]);

        $transaction = Transaction::create([
            'cashier_id' => User::factory()->create()->id,
            'invoice' => 'QR-WH-'.Str::upper(Str::random(6)),
            'cash' => 0, 'change' => 0, 'discount' => 0, 'shipping_cost' => 0,
            'grand_total' => self::PRICE * self::QTY, 'payment_method' => $provider, 'payment_status' => 'pending',
        ]);
        $transaction->forceFill(['origin' => 'qr', 'stock_committed' => false])->save();
        $transaction->details()->create(['product_id' => $product->id, 'qty' => self::QTY, 'price' => self::PRICE * self::QTY]);

        return [$transaction, $product];
    }

    private function notify(string $provider, Transaction $transaction, string $status)
    {
        if ($provider === 'xendit') {
            return $this->withHeader('X-CALLBACK-TOKEN', 'callback-token')->postJson(route('webhooks.xendit'), [
                'external_id' => $transaction->invoice, 'status' => $status, 'id' => 'xnd-'.$transaction->invoice,
            ]);
        }

        $payload = [
            'order_id' => $transaction->invoice, 'status_code' => '200', 'gross_amount' => (string) (self::PRICE * self::QTY),
            'transaction_status' => $status, 'transaction_id' => 'mt-'.$transaction->invoice,
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'server-key');

        return $this->postJson(route('webhooks.midtrans'), $payload);
    }
}
