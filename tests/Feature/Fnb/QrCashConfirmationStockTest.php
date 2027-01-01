<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\Table;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P7-07.1 (#152): a QR order paid in cash and confirmed by the cashier takes its stock out
 * exactly once, through the same settlement path as the payment webhooks.
 */
class QrCashConfirmationStockTest extends TestCase
{
    private const STOCK = 20;

    private const QTY = 3;

    private const PRICE = 25000;

    public function test_confirming_a_cash_qr_order_takes_stock_out_once_and_writes_the_sale_mutation(): void
    {
        $product = $this->product();
        $order = $this->qrOrder($product, Outlet::default());
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);

        $this->confirm($order)->assertSessionHas('success');

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertTrue((bool) $order->fresh()->stock_committed);
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);

        $mutation = $this->saleMutations($order)->sole();
        $this->assertSame('out', $mutation->mutation_type);
        $this->assertSame(self::QTY, (int) $mutation->qty);
        $this->assertSame($order->outlet_id, (int) $mutation->outlet_id);
        $this->assertSame(self::STOCK, (int) $mutation->stock_before);
        $this->assertSame(self::STOCK - self::QTY, (int) $mutation->stock_after);
    }

    public function test_confirming_again_is_refused_and_changes_nothing(): void
    {
        $product = $this->product();
        $order = $this->qrOrder($product, Outlet::default());

        $this->confirm($order)->assertSessionHas('success');
        $this->confirm($order)->assertSessionHas('error');

        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);
        $this->assertSame(1, $this->saleMutations($order)->count());
        $this->assertSame(1, AuditLog::where('event', 'transaction.payment_confirmed')->count());
    }

    public function test_confirming_a_pos_bank_transfer_does_not_take_stock_out_a_second_time(): void
    {
        $product = $this->product();
        // A POS sale takes its stock out at checkout; stock_committed defaults to true.
        $sale = Transaction::create([
            'cashier_id' => User::factory()->create()->id, 'outlet_id' => Outlet::default()->id,
            'invoice' => 'TRX-'.Str::upper(Str::random(8)), 'cash' => 0, 'change' => 0, 'discount' => 0, 'shipping_cost' => 0,
            'grand_total' => self::PRICE * self::QTY, 'payment_method' => 'bank_transfer', 'payment_status' => 'pending',
        ]);
        $sale->details()->create(['product_id' => $product->id, 'qty' => self::QTY, 'price' => self::PRICE * self::QTY]);

        $this->confirm($sale)->assertSessionHas('success');

        $this->assertSame('paid', $sale->fresh()->payment_status);
        $this->assertSame(self::STOCK, (int) $product->fresh()->stock);
        $this->assertSame(0, $this->saleMutations($sale)->count());
    }

    public function test_confirmation_and_webhook_in_either_order_take_stock_out_once(): void
    {
        $this->enableMidtrans();
        $product = $this->product();

        $confirmedFirst = $this->qrOrder($product, Outlet::default(), 'midtrans');
        $this->confirm($confirmedFirst)->assertSessionHas('success');
        $this->notifyMidtrans($confirmedFirst, 'settlement')->assertOk();
        // A late expiry of the abandoned payment link does not undo the confirmation.
        $this->notifyMidtrans($confirmedFirst, 'expire')->assertOk();

        $this->assertSame('paid', $confirmedFirst->fresh()->payment_status);
        $this->assertSame(1, $this->saleMutations($confirmedFirst)->count());
        $this->assertSame(self::STOCK - self::QTY, (int) $product->fresh()->stock);

        $webhookFirst = $this->qrOrder($product, Outlet::default(), 'midtrans');
        $this->notifyMidtrans($webhookFirst, 'settlement')->assertOk();
        $this->confirm($webhookFirst)->assertSessionHas('error');

        $this->assertSame(1, $this->saleMutations($webhookFirst)->count());
        $this->assertSame(self::STOCK - 2 * self::QTY, (int) $product->fresh()->stock);
    }

    public function test_an_ordered_product_cannot_be_deleted_so_the_confirmation_still_takes_its_stock(): void
    {
        $product = $this->product();
        $order = $this->qrOrder($product, Outlet::default());

        try {
            DB::transaction(fn () => $product->delete());
            $this->fail('The foreign key on transaction_details must refuse deleting an ordered product.');
        } catch (QueryException) {
            $this->assertNotNull(Product::find($product->id));
        }

        $this->confirm($order)->assertSessionHas('success');
        $this->assertSame(self::STOCK - self::QTY, (int) Product::find($product->id)->stock);
    }

    public function test_an_order_of_another_outlet_cannot_be_confirmed(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $product = $this->product();
        ProductOutletSetting::query()->create(['product_id' => $product->id, 'outlet_id' => $branch->id, 'stock' => 10, 'available' => true]);
        Product::query()->whereKey($product->id)->increment('stock', 10);
        $order = $this->qrOrder($product, $branch);

        // The cashier has no outlet assigned, so works in the default outlet.
        $this->confirm($order)->assertNotFound();

        $order = Transaction::withoutOutletScope()->findOrFail($order->id);
        $this->assertSame('pending', $order->payment_status);
        $this->assertFalse((bool) $order->stock_committed);
        $this->assertSame(10, $product->fresh()->stockAt($branch->id));
        $this->assertSame(self::STOCK, $product->fresh()->stockAt(Outlet::default()->id));
    }

    private function confirm(Transaction $transaction): TestResponse
    {
        Permission::findOrCreate('transactions-confirm-payment', 'web');
        $cashier = User::factory()->create();
        $cashier->givePermissionTo('transactions-confirm-payment');

        return $this->withSession($this->recentlyConfirmedSession())
            ->actingAs($cashier)
            ->patch(route('transactions.confirm-payment', $transaction->id));
    }

    private function saleMutations(Transaction $transaction)
    {
        return StockMutation::withoutOutletScope()->where('reference_type', 'sale')->where('reference_id', $transaction->id);
    }

    private function qrOrder(Product $product, Outlet $outlet, string $paymentMethod = 'cash'): Transaction
    {
        $table = Table::create([
            'outlet_id' => $outlet->id, 'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(8)),
            'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $session = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');

        $invoice = $this->postJson(route('api.qr.checkout', ['session' => $session]), [
            'items' => [['product_id' => $product->id, 'qty' => self::QTY]],
            'payment_method' => $paymentMethod,
        ])->assertOk()->json('data.invoice');

        return Transaction::withoutOutletScope()->where('invoice', $invoice)->sole();
    }

    private function enableMidtrans(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'midtrans', 'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key', 'midtrans_client_key' => 'client-key',
        ]);
        Http::fake(['https://app.sandbox.midtrans.com/*' => Http::response([
            'redirect_url' => 'https://pay.midtrans.test/invoice', 'token' => 'snap-token',
        ])]);
    }

    private function notifyMidtrans(Transaction $transaction, string $status): TestResponse
    {
        $payload = [
            'order_id' => $transaction->invoice, 'status_code' => '200', 'gross_amount' => (string) $transaction->grand_total,
            'transaction_status' => $status, 'transaction_id' => 'mt-'.$transaction->invoice,
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'server-key');

        return $this->postJson(route('webhooks.midtrans'), $payload);
    }

    private function product(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR Tunai'], ['description' => 'Menu', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QRC-'.Str::upper(Str::random(10)), 'sku' => 'QRC-'.Str::upper(Str::random(10)),
            'title' => 'Menu Tunai', 'description' => 'Menu', 'buy_price' => 15000, 'sell_price' => self::PRICE, 'stock' => self::STOCK,
        ]);
    }
}
