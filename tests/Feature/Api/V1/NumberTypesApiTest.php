<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.9 (#181): amounts and ids that were sent as text instead of numbers (ADR-0008), found by comparing real responses with OpenAPI. */
class NumberTypesApiTest extends TestCase
{
    private const PERMISSIONS = ['dashboard-access', 'receivables-access', 'supplier-returns-access', 'supplier-returns-create'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->actingAs(User::factory()->create()->givePermissionTo(self::PERMISSIONS));
    }

    public function test_receivable_totals_are_integers_here_and_on_the_dashboard(): void
    {
        $customer = Customer::create(['name' => 'Budi', 'no_telp' => '6281200001', 'address' => 'Jl. Uji 1']);
        Receivable::create(['customer_id' => $customer->id, 'invoice' => 'INV-1', 'total' => 150000, 'paid' => 50000, 'status' => 'partial', 'due_date' => now()->addDay()]);

        foreach (['/api/v1/receivables/aging' => 'data.', '/dashboard/receivables/aging' => ''] as $url => $root) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath("{$root}top_customers.0.total_receivable", 150000)
                ->assertJsonPath("{$root}top_customers.0.total_paid", 50000)
                ->assertJsonPath("{$root}collection_rate.total_receivables_amount", 150000)
                ->assertJsonPath("{$root}collection_rate.total_paid_amount", 50000);
        }
    }

    public function test_a_supplier_return_answers_with_integer_ids_when_they_were_sent_as_text(): void
    {
        $category = Category::create(['name' => 'Bahan', 'description' => 'Uji', 'image' => 'c.png']);
        $product = Product::create(['category_id' => $category->id, 'title' => 'Gula', 'sku' => 'GL', 'barcode' => 'GL1', 'buy_price' => 1000, 'sell_price' => 2000, 'stock' => 5]);
        $payable = Payable::create(['supplier_id' => Supplier::create(['name' => 'PT Satu'])->id, 'document_number' => 'X', 'total' => 5000, 'paid' => 0, 'status' => 'unpaid']);

        $this->postJson('/api/v1/supplier-returns', [
            'payable_id' => (string) $payable->id,
            'items' => [['product_id' => $product->id, 'qty_returned' => 1, 'unit_price' => 1000]],
        ])->assertCreated()->assertJsonPath('data.payable_id', $payable->id);
    }
}
