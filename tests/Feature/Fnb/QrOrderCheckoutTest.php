<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-0001 quality gate: an F&B QR order must work with plain products. It needs a table and a
 * session, but no cashier shift and no serial/batch/expiry data, and stock is committed later.
 * P3-04 (#17): the total is computed on the server from the ordered items; the client cannot set it.
 */
class QrOrderCheckoutTest extends TestCase
{
    public function test_qr_order_checkout_needs_no_cashier_shift_or_serial_data(): void
    {
        $product = $this->product(8000);
        $sessionUuid = $this->openSession();

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ]);

        $checkout->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.grand_total', 8000);

        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $this->assertSame('qr', $transaction->origin);
        $this->assertFalse((bool) $transaction->stock_committed, 'Stock is committed later by the queued job, not at QR checkout.');
        $this->assertNull($transaction->cashier_shift_id, 'QR orders are not tied to a cashier shift.');
    }

    public function test_client_supplied_total_is_ignored_and_the_server_total_is_stored(): void
    {
        $coffee = $this->product(18000);
        $cake = $this->product(25000);
        $sessionUuid = $this->openSession();

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $coffee->id, 'qty' => 2], ['product_id' => $cake->id, 'qty' => 1]],
            'grand_total' => 0,          // tampered
            'discount' => 61000,         // not part of the contract
            'payment_method' => 'midtrans',
        ])->assertOk();

        $expected = 2 * 18000 + 25000;
        $checkout->assertJsonPath('data.grand_total', $expected);

        $transaction = Transaction::with('details')->where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $this->assertSame($expected, (int) $transaction->grand_total);
        $this->assertSame(0, (int) $transaction->discount);
        $this->assertSame($expected, (int) $transaction->details->sum('price'), 'total = sum of the stored lines');
        $this->assertSame([2, 1], $transaction->details->sortBy('product_id')->pluck('qty')->map(fn ($q) => (int) $q)->values()->all());
    }

    public function test_active_pricing_rule_is_applied_on_the_server(): void
    {
        $product = $this->product(20000);
        PricingRule::create([
            'name' => 'Promo QR', 'kind' => PricingRule::KIND_STANDARD_DISCOUNT, 'is_active' => true, 'priority' => 100,
            'target_type' => PricingRule::TARGET_PRODUCT, 'product_id' => $product->id, 'customer_scope' => PricingRule::SCOPE_ALL,
            'discount_type' => PricingRule::TYPE_FIXED_AMOUNT, 'discount_value' => 5000,
        ]);

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payment_method' => 'cash',
        ])->assertOk();

        $checkout->assertJsonPath('data.grand_total', 2 * (20000 - 5000));
        $detail = Transaction::with('details')->where('invoice', $checkout->json('data.invoice'))->firstOrFail()->details->first();
        $this->assertSame('Promo QR', $detail->pricing_rule_name);
        $this->assertSame(15000, (int) $detail->unit_price);
    }

    public function test_qr_checkout_writes_the_fnb_snapshot_and_queues_the_order(): void
    {
        $product = $this->product(12000);
        $sessionUuid = $this->openSession();
        $session = TableSession::with('table')->where('session_uuid', $sessionUuid)->sole();
        $order = fn () => $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertOk()->json('data.invoice');

        $first = Transaction::where('invoice', $order())->sole();
        $second = Transaction::where('invoice', $order())->sole();

        $snapshot = FnbTransactionSnapshot::where('transaction_id', $first->id)->sole();
        $this->assertSame($session->id, $snapshot->table_session_id);
        $this->assertSame($session->table->id, $snapshot->table_id);
        $this->assertSame($session->table->name, $snapshot->table_name);
        $this->assertSame($first->outlet_id, $snapshot->outlet_id);
        $this->assertSame($sessionUuid, $snapshot->display['session_uuid']);

        $queue = FnbOrderQueue::query()->whereIn('transaction_id', [$first->id, $second->id])->orderBy('queue_number')->get();
        $this->assertSame([1, 2], $queue->pluck('queue_number')->all());
        $this->assertSame([$first->id, $second->id], $queue->pluck('transaction_id')->all());
        $this->assertSame(['queued', 'queued'], $queue->pluck('status')->all());

        // One payment aggregate: payment stays on the transaction.
        $this->assertSame('pending', $first->payment_status);
        $this->assertSame('fnb', $first->business_profile);

        // The line keeps the product as sold, even after the catalog changes.
        $product->update(['title' => 'Menu baru']);
        $this->assertSame('Menu 12000', $first->details()->first()->product_title);
    }

    public function test_unknown_session_is_rejected(): void
    {
        $product = $this->product(8000);
        $body = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'];

        $this->postJson(route('api.qr.checkout', ['session' => (string) Str::uuid()]), $body)->assertNotFound();

        $this->assertSame(0, Transaction::count());
    }

    /** P4-01: a closed or expired session can no longer be used, whether for the menu or checkout. */
    public function test_closed_or_expired_session_is_rejected_with_410(): void
    {
        $product = $this->product(8000);
        $body = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'];

        $closedUuid = $this->openSession();
        TableSession::where('session_uuid', $closedUuid)->update(['status' => 'closed']);
        $this->postJson(route('api.qr.checkout', ['session' => $closedUuid]), $body)->assertStatus(410);

        $expiredUuid = $this->openSession();
        TableSession::where('session_uuid', $expiredUuid)->update(['expires_at' => now()->subMinute()]);
        $this->postJson(route('api.qr.checkout', ['session' => $expiredUuid]), $body)->assertStatus(410);

        $this->assertSame(0, Transaction::count());
    }

    public function test_items_are_required_and_validated(): void
    {
        $sessionUuid = $this->openSession();
        $url = route('api.qr.checkout', ['session' => $sessionUuid]);

        $this->postJson($url, ['grand_total' => 8000, 'payment_method' => 'cash'])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson($url, ['items' => [['product_id' => 999999, 'qty' => 1]], 'payment_method' => 'cash'])->assertStatus(422)->assertJsonValidationErrors('items.0.product_id');
        $product = $this->product(8000);
        $this->postJson($url, ['items' => [['product_id' => $product->id, 'qty' => 0]], 'payment_method' => 'cash'])->assertStatus(422)->assertJsonValidationErrors('items.0.qty');

        $this->assertSame(0, Transaction::count());
    }

    private function openSession(): string
    {
        $table = Table::create([
            'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()
            ->json('data.session.session_uuid');
        $this->assertNotEmpty($sessionUuid);

        return $sessionUuid;
    }

    private function product(int $sellPrice): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => 'Menu '.$sellPrice, 'description' => 'Menu QR', 'buy_price' => (int) ($sellPrice * 0.6), 'sell_price' => $sellPrice, 'stock' => 50,
        ]);
    }
}
