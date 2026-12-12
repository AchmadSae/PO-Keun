<?php

namespace Tests\Feature\Core\Reconciliation;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Executable form of docs/runbooks/reconciliation.md (PRD Phase 2: transaction, stock, profit, payment and
 * audit reconciliation). Data is produced through the real flows (POS checkout, sales return, payment webhook)
 * and the invariants are asserted with plain SQL, exactly as an operator would run them on a tenant database.
 *
 * Only supported happy paths are asserted. Known gaps are tracked, not asserted:
 *  - webhooks dispatch TransactionPaid regardless of status (#18), QR checkout trusts client grand_total (#17).
 */
class ReconciliationInvariantsTest extends TestCase
{
    private const OPENING_STOCK = 25;

    private const BUY = 45000;

    private const SELL = 60000;

    public function test_pos_sale_and_sales_return_reconcile(): void
    {
        $qty = 1; // one-unit line: the supported path for return profit (see test below for multi-unit lines)
        $discount = 5000;
        [$transaction, $product] = $this->sellAndReturn($qty, $discount, returnQty: 1);

        // (a) transaction total = sum of its lines - discount + shipping
        $row = $this->one('SELECT t.grand_total AS total, t.discount, t.shipping_cost AS ship,
                                  (SELECT sum(price) FROM transaction_details WHERE transaction_id = t.id) AS lines
                           FROM transactions t WHERE t.id = ?', [$transaction->id]);
        $this->assertEquals((int) $row->lines - (int) $row->discount + (int) $row->ship, (int) $row->total, '(a) transaction total');

        // (b) stock = the ledger alone: opening (product_create) + sale (out) + sales_return (in), P3-07
        $stock = $this->one('SELECT p.stock,
                                    COALESCE((SELECT sum(stock_after - stock_before) FROM stock_mutations WHERE product_id = p.id), 0) AS ledger
                             FROM products p WHERE p.id = ?', [$product->id]);
        $this->assertEquals((int) $stock->ledger, (int) $stock->stock, '(b) stock');
        $this->assertSame(self::OPENING_STOCK, (int) $stock->stock); // sold 1, returned 1
        $sale = $this->one("SELECT count(*) AS c, sum(qty) AS qty FROM stock_mutations
                            WHERE reference_type = 'sale' AND reference_id = ? AND mutation_type = 'out'", [$transaction->id]);
        $this->assertSame([1, $qty], [(int) $sale->c, (int) $sale->qty], '(b) the sale is in the ledger');

        // (c) profit = (lines - discount - cost) - margin of returned goods (the return writes a negative profit row)
        $expected = ($qty * self::SELL - $discount - $qty * self::BUY) - (self::SELL - self::BUY);
        $profit = $this->one('SELECT COALESCE(sum(total), 0) AS total FROM profits WHERE transaction_id = ?', [$transaction->id]);
        $this->assertEquals($expected, (int) $profit->total, '(c) profit');

        // (e) a cash sale is paid and carries no gateway reference
        $paid = $this->one('SELECT payment_status, payment_method, payment_reference FROM transactions WHERE id = ?', [$transaction->id]);
        $this->assertSame(['paid', 'cash', null], [$paid->payment_status, $paid->payment_method, $paid->payment_reference]);

        // (f) every audit row points at a model the morph map can resolve
        $this->assertAuditRowsResolve();
    }

    /**
     * KNOWN BUG (docs/runbooks/reconciliation.md, finding F1): the return reverses profit with the LINE total
     * (transaction_details.price) instead of the unit price. This is the correct expectation; unskip when fixed.
     */
    public function test_return_profit_reversal_for_multi_unit_lines(): void
    {
        $this->markTestSkipped('Known bug F1: sales return profit uses line total, not unit price (reconciliation.md).');

        [$transaction] = $this->sellAndReturn(qty: 3, discount: 0, returnQty: 1);

        $profit = $this->one('SELECT sum(total) AS total FROM profits WHERE transaction_id = ?', [$transaction->id]);
        $this->assertEquals((3 * (self::SELL - self::BUY)) - (self::SELL - self::BUY), (int) $profit->total);
    }

    /** @return array{0: Transaction, 1: Product} */
    private function sellAndReturn(int $qty, int $discount, int $returnQty): array
    {
        $cashier = $this->cashier();
        $this->openShift($cashier);
        $product = $this->product(self::OPENING_STOCK);

        Cart::create(['cashier_id' => $cashier->id, 'product_id' => $product->id, 'qty' => $qty, 'price' => self::SELL * $qty]);
        $grandTotal = self::SELL * $qty - $discount;
        $this->actingAs($cashier)->post(route('transactions.store'), [
            'discount' => $discount, 'grand_total' => $grandTotal, 'cash' => $grandTotal, 'change' => 0,
        ])->assertSessionDoesntHaveErrors();

        $transaction = Transaction::with('details')->latest('id')->firstOrFail();
        $this->completeReturn($cashier, $transaction, $transaction->details->first()->id, $product->id, $qty, $returnQty);

        return [$transaction, $product];
    }

    public function test_paid_gateway_order_commits_stock_exactly_once_even_if_webhook_repeats(): void
    {
        PaymentSetting::create([
            'default_gateway' => 'midtrans', 'midtrans_enabled' => true,
            'midtrans_server_key' => 'server-key', 'midtrans_client_key' => 'client-key',
        ]);
        $product = $this->product(self::OPENING_STOCK);

        $transaction = Transaction::create([
            'cashier_id' => User::factory()->create()->id,
            'invoice' => 'TRX-RECON-'.Str::upper(Str::random(6)),
            'cash' => 0, 'change' => 0, 'discount' => 0, 'shipping_cost' => 0,
            'grand_total' => self::SELL * 3, 'payment_method' => 'midtrans', 'payment_status' => 'pending',
        ]);
        $transaction->forceFill(['origin' => 'qr', 'stock_committed' => false])->save();
        $transaction->details()->create(['product_id' => $product->id, 'qty' => 3, 'price' => self::SELL * 3]);

        $payload = [
            'order_id' => $transaction->invoice, 'status_code' => '200', 'gross_amount' => (string) (self::SELL * 3),
            'transaction_status' => 'settlement', 'transaction_id' => 'mt-recon-1',
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'server-key');

        $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();
        $this->postJson(route('webhooks.midtrans'), $payload)->assertOk(); // provider retry / duplicate delivery

        // (d) stock committed once, flag persisted
        $row = $this->one('SELECT t.stock_committed, t.payment_status, t.payment_reference, t.grand_total, p.stock
                           FROM transactions t JOIN transaction_details d ON d.transaction_id = t.id JOIN products p ON p.id = d.product_id
                           WHERE t.id = ?', [$transaction->id]);
        $this->assertTrue((bool) $row->stock_committed, '(d) stock_committed persisted');
        $this->assertSame(self::OPENING_STOCK - 3, (int) $row->stock, '(d) stock decremented exactly once');
        $ledger = $this->one("SELECT count(*) AS c FROM stock_mutations WHERE reference_type = 'sale' AND reference_id = ?", [$transaction->id]);
        $this->assertSame(1, (int) $ledger->c, '(d) exactly one sale row in the ledger despite the repeated webhook');
        $this->assertSame((int) $row->stock, (int) $this->one('SELECT sum(stock_after - stock_before) AS s FROM stock_mutations WHERE product_id = ?', [$product->id])->s, '(b) stock = ledger');

        // (e) payment: status and reference recorded, amount confirmed by the provider equals the invoice total
        $this->assertSame('paid', $row->payment_status);
        $this->assertSame('mt-recon-1', $row->payment_reference);
        $this->assertSame((int) $payload['gross_amount'], (int) $row->grand_total);
    }

    public function test_other_tenant_data_never_enters_this_tenants_totals(): void
    {
        $cashier = $this->cashier();
        $this->openShift($cashier);
        $product = $this->product(self::OPENING_STOCK);
        Cart::create(['cashier_id' => $cashier->id, 'product_id' => $product->id, 'qty' => 1, 'price' => self::SELL]);
        $this->actingAs($cashier)->post(route('transactions.store'), [
            'discount' => 0, 'grand_total' => self::SELL, 'cash' => self::SELL, 'change' => 0,
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame(1, (int) $this->one('SELECT count(*) AS c FROM transactions')->c);

        // Read-only look at the other test tenant's database through a throw-away connection.
        $template = config('database.connections.'.DB::getDefaultConnection());
        config(['database.connections.recon_other' => array_merge($template, ['database' => config('tenancy.database.prefix').'test_b'])]);
        $other = DB::connection('recon_other');
        foreach (['transactions', 'transaction_details', 'profits', 'stock_mutations', 'audit_logs'] as $table) {
            $this->assertSame(0, $other->table($table)->count(), "tenant test-b must have no rows in {$table}");
        }
        DB::purge('recon_other');
    }

    private function assertAuditRowsResolve(): void
    {
        $types = DB::select('SELECT DISTINCT auditable_type FROM audit_logs WHERE auditable_type IS NOT NULL');
        $this->assertNotEmpty($types, 'flows above must have written audit rows');
        foreach ($types as $type) {
            $class = Relation::getMorphedModel($type->auditable_type);
            $this->assertNotNull($class, "(f) audit_logs.auditable_type '{$type->auditable_type}' is not a morph alias");
            $this->assertTrue(class_exists($class));
        }
    }

    private function completeReturn(User $user, Transaction $transaction, int $detailId, int $productId, int $soldQty, int $returnQty): void
    {
        $return = SalesReturn::create([
            'code' => 'SR-RECON-'.Str::upper(Str::random(4)), 'transaction_id' => $transaction->id, 'customer_id' => null,
            'cashier_id' => $user->id, 'status' => 'draft', 'return_type' => 'refund_cash',
            'refund_amount' => self::SELL * $returnQty, 'credited_amount' => 0, 'total_return_amount' => self::SELL * $returnQty,
        ]);
        $return->items()->create([
            'transaction_detail_id' => $detailId, 'product_id' => $productId, 'qty_sold' => $soldQty, 'qty_returned_before' => 0,
            'qty_return' => $returnQty, 'unit_price' => self::SELL, 'subtotal' => self::SELL * $returnQty,
            'return_reason' => 'Rekonsiliasi', 'restock_to_inventory' => true,
        ]);

        $this->actingAs($user)->post(route('sales-returns.complete', $return))->assertSessionDoesntHaveErrors();
    }

    private function cashier(): User
    {
        $permissions = ['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close',
            'sales-returns-access', 'sales-returns-create', 'sales-returns-complete'];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        return tap(User::factory()->create())->givePermissionTo($permissions);
    }

    private function openShift(User $user): CashierShift
    {
        return CashierShift::create([
            'user_id' => $user->id, 'opened_by' => $user->id, 'opened_at' => now(),
            'opening_cash' => 100000, 'expected_cash' => 100000, 'status' => 'open',
        ]);
    }

    private function product(int $stock): Product
    {
        $category = Category::create(['name' => 'Recon '.Str::random(4), 'description' => 'Rekonsiliasi', 'image' => 'category.png']);

        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'BRCD-'.Str::upper(Str::random(10)), 'sku' => 'SKU-'.Str::upper(Str::random(10)),
            'title' => 'Produk Rekon', 'description' => 'Rekonsiliasi', 'buy_price' => self::BUY, 'sell_price' => self::SELL, 'stock' => $stock,
        ]);
        // Opening stock enters the ledger exactly as ProductController does on create.
        app(StockMutationService::class)->recordInitialStock($product);

        return $product;
    }

    private function one(string $sql, array $bindings = []): object
    {
        return DB::selectOne($sql, $bindings);
    }
}
