<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P7-07.1 (#152): cashier confirmations and webhooks that arrive together settle an order once,
 * and a confirmation in one tenant never touches another tenant's order.
 *
 * Dedicated tenants and no wrapping transaction: forked processes need committed fixtures
 * (see QueueNumberConcurrencyTest), and switching tenants drops a transaction.
 */
class QrPaymentSettlementRaceTest extends TestCase
{
    private const STOCK = 20;

    private const QTY = 3;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_simultaneous_confirmations_and_webhooks_settle_the_order_once(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is not available in this PHP build.');
        }

        $this->createBareTenant('test-settle-race');
        $this->actingInTenant('test-settle-race');
        PaymentSetting::create([
            'default_gateway' => 'midtrans', 'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key', 'midtrans_client_key' => 'client-key',
        ]);
        $cashier = $this->cashier();
        [$order, $product] = $this->order('QR-RACE');
        $confirmUrl = route('transactions.confirm-payment', $order->id);
        $webhookUrl = route('webhooks.midtrans');

        DB::purge('tenant');
        DB::purge('central');

        // The parent holds the order's row lock while every child starts, so all of them have
        // read the order as `pending` before the first one is allowed to change it.
        $childrenStart = microtime(true) + 1;
        $release = $childrenStart + 3;

        $pids = [];
        foreach (['confirm', 'confirm', 'confirm', 'webhook', 'webhook', 'webhook'] as $action) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('pcntl_fork failed.');
            }

            if ($pid === 0) {
                try {
                    usleep((int) max(0, ($childrenStart - microtime(true)) * 1e6));
                    $response = $action === 'confirm'
                        ? $this->withSession($this->recentlyConfirmedSession())->actingAs($cashier)->patch($confirmUrl)
                        : $this->postJson($webhookUrl, $this->settlement($order));
                    exit(in_array($response->getStatusCode(), [200, 302], true) ? 0 : 1);
                } catch (\Throwable) {
                    exit(1);
                }
            }

            $pids[] = $pid;
        }

        DB::connection('tenant')->beginTransaction();
        DB::connection('tenant')->table('transactions')->where('id', $order->id)->lockForUpdate()->first();
        usleep((int) max(0, ($release - microtime(true)) * 1e6));
        DB::connection('tenant')->rollBack();

        $failures = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $failures += pcntl_wexitstatus($status) === 0 ? 0 : 1;
        }

        $this->assertSame(0, $failures, 'Every confirmation and webhook must get a normal response.');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);
        $this->assertSame(1, StockMutation::withoutOutletScope()->where('reference_type', 'sale')->where('reference_id', $order->id)->count());
        $this->assertLessThanOrEqual(1, AuditLog::where('event', 'transaction.payment_confirmed')->count(), 'At most one confirmation settles the order.');
    }

    public function test_confirmation_does_not_touch_the_same_order_id_in_another_tenant(): void
    {
        $fixtures = [];
        foreach (['test-settle-a', 'test-settle-b'] as $slug) {
            $this->createBareTenant($slug);
            $this->actingInTenant($slug);
            [$order, $product] = $this->order('QR-'.$slug);
            $fixtures[$slug] = ['order' => $order->id, 'product' => $product->id];
        }
        $this->assertSame($fixtures['test-settle-a'], $fixtures['test-settle-b'], 'Both tenants must use the same ids.');

        $this->actingInTenant('test-settle-a');
        $this->withSession($this->recentlyConfirmedSession())
            ->actingAs($this->cashier())
            ->patch(route('transactions.confirm-payment', $fixtures['test-settle-a']['order']))
            ->assertSessionHas('success');

        foreach (['test-settle-a' => ['paid', true, self::STOCK - self::QTY, 1], 'test-settle-b' => ['pending', false, self::STOCK, 0]] as $slug => $expected) {
            $this->actingInTenant($slug);
            $order = Transaction::withoutOutletScope()->findOrFail($fixtures[$slug]['order']);

            $this->assertSame('QR-'.$slug, $order->invoice);
            $this->assertSame($expected, [
                $order->payment_status,
                (bool) $order->stock_committed,
                (int) Product::findOrFail($fixtures[$slug]['product'])->stock,
                StockMutation::withoutOutletScope()->where('reference_type', 'sale')->count(),
            ], $slug);
        }
    }

    private function cashier(): User
    {
        Permission::findOrCreate('transactions-confirm-payment', 'web');
        $cashier = User::factory()->create();
        $cashier->givePermissionTo('transactions-confirm-payment');

        return $cashier;
    }

    /** @return array{0: Transaction, 1: Product} */
    private function order(string $invoice): array
    {
        $category = Category::create(['name' => 'Menu', 'description' => 'Menu', 'image' => 'category.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png', 'barcode' => 'B-'.$invoice, 'sku' => 'S-'.$invoice,
            'title' => 'Menu', 'description' => 'Menu', 'buy_price' => 6000, 'sell_price' => 10000, 'stock' => self::STOCK,
        ]);
        $order = Transaction::create([
            'invoice' => $invoice, 'cash' => 0, 'change' => 0, 'discount' => 0, 'shipping_cost' => 0,
            'grand_total' => 10000 * self::QTY, 'payment_method' => 'midtrans', 'payment_status' => 'pending',
        ]);
        $order->forceFill(['origin' => 'qr', 'stock_committed' => false])->save();
        $order->details()->create(['product_id' => $product->id, 'qty' => self::QTY, 'price' => 10000 * self::QTY]);

        return [$order, $product];
    }

    /** @return array<string, string> */
    private function settlement(Transaction $order): array
    {
        $amount = (string) $order->grand_total;

        return [
            'order_id' => $order->invoice, 'status_code' => '200', 'gross_amount' => $amount,
            'transaction_status' => 'settlement', 'transaction_id' => 'mt-'.$order->invoice,
            'signature_key' => hash('sha512', $order->invoice.'200'.$amount.'server-key'),
        ];
    }
}
