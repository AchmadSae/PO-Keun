<?php

namespace Tests\Feature\Core\Reconciliation;

use App\Models\User;
use Database\Seeders\Tenant\RetailSampleSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P2-03: the reconciliation invariants of docs/runbooks/reconciliation.md hold on the `retail_store`
 * sample fixture (RetailSampleSeeder), asserted with the same plain SQL an operator would run.
 */
class RetailFixtureReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();
        $this->seed(RetailSampleSeeder::class);
    }

    public function test_transaction_totals_reconcile(): void
    {
        $rows = DB::select('SELECT t.invoice, t.grand_total, sum(d.price) - t.discount + t.shipping_cost AS expected
                            FROM transactions t JOIN transaction_details d ON d.transaction_id = t.id
                            GROUP BY t.id');

        $this->assertCount(count(RetailSampleSeeder::SALES), $rows);
        foreach ($rows as $row) {
            $this->assertEquals((int) $row->expected, (int) $row->grand_total, "(a) {$row->invoice}");
        }
    }

    public function test_stock_reconciles_against_opening_sales_and_ledger(): void
    {
        // P3-07: the ledger alone explains stock (opening + restock - sales).
        $rows = DB::select("SELECT p.sku, p.stock,
                                   COALESCE((SELECT sum(stock_after - stock_before) FROM stock_mutations WHERE product_id = p.id), 0) AS ledger,
                                   COALESCE((SELECT sum(qty) FROM transaction_details WHERE product_id = p.id), 0) AS sold,
                                   COALESCE((SELECT sum(qty) FROM stock_mutations WHERE product_id = p.id AND reference_type = 'sale'), 0) AS ledger_sold
                            FROM products p");

        $this->assertCount(count(RetailSampleSeeder::PRODUCTS), $rows);
        foreach ($rows as $row) {
            $expected = RetailSampleSeeder::PRODUCTS[$row->sku][4] + (RetailSampleSeeder::RESTOCK[$row->sku] ?? 0) - (int) $row->sold;
            $this->assertSame((int) $row->ledger, (int) $row->stock, "(b) {$row->sku} stock = ledger");
            $this->assertSame($expected, (int) $row->stock, "(b) {$row->sku} opening + restock - sold");
            $this->assertSame((int) $row->sold, (int) $row->ledger_sold, "(b) {$row->sku} every sale is in the ledger");
            $this->assertGreaterThanOrEqual(0, (int) $row->stock, "(b) {$row->sku} not negative");
        }
    }

    public function test_profit_equals_margin_minus_discount(): void
    {
        $rows = DB::select('SELECT t.invoice, t.discount,
                                   (SELECT sum(total) FROM profits WHERE transaction_id = t.id) AS profit,
                                   (SELECT sum(d.price - p.buy_price * d.qty) FROM transaction_details d JOIN products p ON p.id = d.product_id
                                     WHERE d.transaction_id = t.id) AS margin
                            FROM transactions t');

        foreach ($rows as $row) {
            $this->assertEquals((int) $row->margin - (int) $row->discount, (int) $row->profit, "(c) {$row->invoice}");
        }
    }

    public function test_cash_sales_are_paid_without_gateway_reference(): void
    {
        $this->assertSame(0, (int) DB::selectOne("SELECT count(*) AS c FROM transactions
                                                 WHERE payment_status <> 'paid' OR payment_method <> 'cash' OR payment_reference IS NOT NULL")->c, '(e)');
    }

    public function test_retail_identifiers_are_unique_and_valid(): void
    {
        $products = DB::select('SELECT sku, barcode FROM products');

        $this->assertSame(count($products), count(array_unique(array_column($products, 'sku'))));
        $this->assertSame(count($products), count(array_unique(array_column($products, 'barcode'))));
        foreach ($products as $product) {
            $this->assertMatchesRegularExpression('/^\d{13}$/', $product->barcode);
            $this->assertSame($product->barcode, RetailSampleSeeder::ean13(substr($product->barcode, 0, 12)), "EAN-13 check digit of {$product->sku}");
        }
    }
}
