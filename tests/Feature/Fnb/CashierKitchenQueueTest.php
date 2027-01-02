<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Core\Sales\Events\CashierSaleRecorded;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SoldExtras;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\QueueDisplayService;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-07.3 (#154): cashier sales of an F&B outlet join the kitchen queue, with a ticket the kitchen can work from. */
class CashierKitchenQueueTest extends TestCase
{
    private const PERMISSIONS = ['transactions-access', 'transactions-confirm-payment', 'kitchen-access'];

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->cashier = $this->cashierAt(Outlet::default());
        $this->actingAs($this->cashier);
    }

    public function test_a_paid_cashier_order_reaches_the_kitchen_with_a_complete_ticket(): void
    {
        $product = $this->product();
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => false]);
        $group->products()->attach($product);
        $boba = $group->modifiers()->create(['name' => 'Boba', 'price_delta' => 5000, 'is_active' => true]);
        $table = $this->table();

        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $table->id])->assertOk();
        $this->addItem($product, 2, ['modifier_ids' => [$boba->id], 'note' => 'Es sedikit']);
        $sale = $this->checkout(['cash' => 30000]);

        $this->assertSame('INV-001', $sale['queue_number']);
        $this->get("/api/v1/transactions/{$sale['id']}")->assertOk()->assertJsonPath('data.queue_number', 'INV-001');

        $ticket = collect($this->tickets())->sole();
        $this->assertSame(
            ['INV-001', 'queued', $sale['invoice'], 'cashier', 'dine_in', ['id' => $table->id, 'name' => $table->name]],
            [$ticket['queue_number'], $ticket['status'], $ticket['invoice'], $ticket['origin'], $ticket['order_type'], $ticket['table']]
        );
        $this->assertSame([[
            'product_title' => $product->title, 'qty' => 2, 'note' => 'Es sedikit',
            'modifiers' => [['group_name' => 'Topping', 'modifier_name' => 'Boba', 'qty' => 2]],
        ]], $ticket['items']);
        $this->assertSame(['processing' => ['INV-001'], 'ready' => []], $this->display());

        $this->patch("/api/v1/kitchen/orders/{$ticket['id']}/status", ['status' => 'preparing'])->assertOk();
        $this->patch("/api/v1/kitchen/orders/{$ticket['id']}/status", ['status' => 'ready'])->assertOk();
        $this->assertSame(['processing' => [], 'ready' => ['INV-001']], $this->display());
    }

    public function test_the_receipt_shows_the_queue_number(): void
    {
        $this->addItem($this->product());
        $sale = Transaction::with(['details.product', 'cashier', 'customer'])->findOrFail($this->checkout()['id']);
        app(SoldExtras::class)->load(collect([$sale]));
        $store = ['name' => 'Toko', 'logo' => null, 'logo_data' => null, 'address' => '', 'phone' => '', 'email' => '', 'website' => ''];

        foreach (['58', '80'] as $size) {
            $render = fn () => view("pdf.receipt_{$size}", ['transaction' => $sale, 'store' => $store, 'barcode' => ''])->render();
            $sale->setAttribute('queue_number', 'INV-001');
            $this->assertStringContainsString('INV-001', $render());
            $sale->setAttribute('queue_number', null);
            $this->assertStringNotContainsString('Nomor antrean', $render());
            $this->get("/api/v1/documents/transactions/{$sale->invoice}/receipt/{$size}")->assertOk();
        }
    }

    public function test_cashier_and_qr_orders_share_one_numbering_per_outlet_and_day(): void
    {
        $product = $this->product();
        $this->travelTo(now('Asia/Jakarta')->setTime(23, 30));

        $this->addItem($product);
        $this->assertSame('INV-001', $this->checkout()['queue_number']);
        $this->assertSame('INV-002', $this->qrOrder($this->table(), [['product_id' => $product->id, 'qty' => 1]])['queue_number']);
        $this->addItem($product);
        $this->assertSame('INV-003', $this->checkout()['queue_number']);

        // Another outlet counts on its own.
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        DB::table('product_outlet_settings')->updateOrInsert(['product_id' => $product->id, 'outlet_id' => $branch->id], ['stock' => 5]);
        $owner = $this->cashier;
        $this->actingAs($this->cashierAt($branch));
        $this->addItem($product);
        $this->assertSame('INV-001', $this->checkout()['queue_number']);
        $this->assertCount(1, $this->tickets());
        $foreign = FnbOrderQueue::withoutOutletScope()->where('outlet_id', Outlet::default()->id)->value('id');
        $this->patch("/api/v1/kitchen/orders/{$foreign}/status", ['status' => 'preparing'])->assertNotFound();

        // Midnight in the store, still the same day in UTC.
        $this->travelTo(now('Asia/Jakarta')->addDay()->setTime(0, 30));
        $this->actingAs($owner);
        $this->addItem($product);
        $sale = $this->checkout();
        $this->assertSame('INV-001', $sale['queue_number']);
        $this->assertSame($sale['invoice'], last($this->tickets())['invoice'], 'Yesterday\'s unfinished orders come first.');
        $this->assertSame(['INV-001'], $this->display()['processing'], 'The queue screen shows today only.');
    }

    public function test_pay_later_goes_to_the_kitchen_and_an_unconfirmed_transfer_waits(): void
    {
        $product = $this->product();
        $customer = Customer::create(['name' => 'Pelanggan', 'no_telp' => '0812', 'address' => 'Jl. Uji']);
        $this->addItem($product);
        $credit = $this->checkout(['pay_later' => true, 'customer_id' => $customer->id, 'due_date' => now()->addWeek()->toDateString()]);
        $this->assertSame('unpaid', $credit['payment_status']);

        PaymentSetting::query()->delete();
        PaymentSetting::create(['default_gateway' => 'bank_transfer', 'bank_transfer_enabled' => true]);
        $bank = BankAccount::create(['bank_name' => 'BCA', 'account_number' => '1', 'account_name' => 'Toko', 'is_active' => true]);
        $this->addItem($product);
        $transfer = $this->checkout(['payment_gateway' => 'bank_transfer', 'bank_account_id' => $bank->id]);
        $this->assertSame(['pending', 'INV-002'], [$transfer['payment_status'], $transfer['queue_number']]);

        $this->assertSame([$credit['invoice']], array_column($this->tickets(), 'invoice'));
        $this->assertSame(['INV-001'], $this->display()['processing']);

        $this->withSession(['auth.password_confirmed_at' => time()])->patch("/api/v1/transactions/{$transfer['id']}/confirm-payment")->assertOk()->assertJsonPath('data.queue_number', 'INV-002');
        $this->assertSame([$credit['invoice'], $transfer['invoice']], array_column($this->tickets(), 'invoice'));
        $this->assertSame(['INV-001', 'INV-002'], $this->display()['processing']);
    }

    public function test_an_unpaid_qr_order_cannot_enter_the_kitchen_by_naming_pay_later(): void
    {
        $table = $this->table();
        $session = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');
        $this->postJson(route('api.qr.checkout', ['session' => $session]), [
            'items' => [['product_id' => $this->product()->id, 'qty' => 1]], 'payment_method' => 'pay_later',
        ]);

        $this->assertSame([], $this->tickets());
        $this->assertSame([], $this->display()['processing']);
    }

    public function test_a_failed_checkout_leaves_no_queue(): void
    {
        $product = $this->product();
        $this->addItem($product);
        $this->post('/api/v1/transactions', ['cash' => 1])->assertStatus(422);
        $this->assertSame(0, FnbOrderQueue::count());

        // Something after the queue row fails: the sale and its number go together.
        Event::listen(CashierSaleRecorded::class, function () {
            $this->assertSame(1, FnbOrderQueue::count());
            throw ValidationException::withMessages(['items' => 'Gagal']);
        });
        $this->post('/api/v1/transactions', ['cash' => 10000])->assertStatus(422);
        $this->assertSame(0, FnbOrderQueue::count() + Transaction::count());
        $this->assertSame(1, Cart::count());
    }

    public function test_a_qr_order_whose_payment_link_fails_leaves_no_queue(): void
    {
        PaymentSetting::query()->delete();
        PaymentSetting::create(['default_gateway' => 'midtrans', 'midtrans_enabled' => true, 'midtrans_server_key' => 'k', 'midtrans_client_key' => 'c']);
        $this->mock(PaymentGatewayManager::class)->shouldReceive('createPayment')->once()->andThrow(new PaymentGatewayException('down'));

        $this->post($this->qrCheckoutUrl($this->table()), [
            'items' => [['product_id' => $this->product()->id, 'qty' => 1]], 'payment_method' => 'midtrans',
        ])->assertStatus(422)->assertJsonPath('code', 'payment_gateway_unavailable');
        $this->assertSame(0, FnbOrderQueue::count() + Transaction::count());
    }

    public function test_a_retail_sale_creates_no_queue(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $this->addItem($this->product());
        $this->assertNull($this->checkout()['queue_number']);
        $this->assertSame(0, FnbOrderQueue::count());
    }

    public function test_a_qr_order_carries_a_note_per_item(): void
    {
        $product = $this->product();
        $table = $this->table();
        $item = ['product_id' => $product->id, 'qty' => 1];
        $order = $this->qrOrder($table, [$item, [...$item, 'note' => ' Tanpa es '], [...$item, 'note' => 'Tanpa es'], [...$item, 'note' => '']]);
        $expected = [['Tanpa es', 2], [null, 2]];
        $lines = fn (array $items) => collect($items)->sortByDesc('note')->map(fn (array $item) => [$item['note'], $item['qty']])->values()->all();

        $this->assertSame($expected, $lines($this->get("/api/v1/public/orders/{$order['order_token']}")->assertOk()->json('data.items')));
        $this->assertSame([], $this->tickets());

        Transaction::where('invoice', $order['invoice'])->update(['payment_status' => 'paid']);
        $ticket = collect($this->tickets())->sole();
        $this->assertSame($expected, $lines($ticket['items']));
        $this->assertSame(['qr', null, $table->name], [$ticket['origin'], $ticket['order_type'], $ticket['table']['name']]);

        foreach ([$this->qrCheckoutUrl($table), str_replace('/api/v1/public/table-sessions/', '/api/qr/', $this->qrCheckoutUrl($table))] as $url) {
            $this->postJson($url, ['items' => [[...$item, 'note' => str_repeat('x', 201)]], 'payment_method' => 'cash'])
                ->assertStatus(422)->assertJsonValidationErrors('items.0.note');
        }
    }

    /** @return list<array<string, mixed>> */
    private function tickets(): array
    {
        return $this->get('/api/v1/kitchen/orders')->assertOk()->json('data');
    }

    private function display(): array
    {
        return app(QueueDisplayService::class)->present(Outlet::default()->id);
    }

    private function addItem(Product $product, int $qty = 1, array $extra = []): void
    {
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => $qty, ...$extra])->assertCreated();
    }

    private function checkout(array $payment = ['cash' => 10000]): array
    {
        return $this->post('/api/v1/transactions', $payment)->assertCreated()->json('data');
    }

    private function qrCheckoutUrl(Table $table): string
    {
        $session = $this->get("/api/v1/public/qr/{$table->qr_uuid}")->assertOk()->json('data.session.session_uuid');

        return "/api/v1/public/table-sessions/{$session}/checkout";
    }

    private function qrOrder(Table $table, array $items): array
    {
        return $this->post($this->qrCheckoutUrl($table), ['items' => $items, 'payment_method' => 'cash'])->assertCreated()->json('data');
    }

    private function cashierAt(Outlet $outlet): User
    {
        $user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $outlet->users()->attach($user);
        CashierShift::create([
            'outlet_id' => $outlet->id, 'user_id' => $user->id, 'opened_by' => $user->id, 'opened_at' => now(),
            'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
        ]);

        return $user;
    }

    private function product(): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(6), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::upper(Str::random(10)), 'sku' => 'S-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(6), 'description' => 'Uji', 'buy_price' => 1000, 'sell_price' => 10000, 'stock' => 50,
        ]);
    }

    private function table(): Table
    {
        return Table::create([
            'outlet_id' => Outlet::default()->id, 'name' => 'Meja '.Str::random(5), 'slug' => 'meja-'.Str::lower(Str::random(8)),
            'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => Table::STATUS_AVAILABLE,
        ]);
    }
}
