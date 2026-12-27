<?php

namespace Tests\Feature\Core\Customer;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\ReceivableService;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Services\PayableAgingService;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P6-08 (#109): GET /dashboard/receivables/aging answered 500 on PostgreSQL (a select
 * alias inside an ORDER BY expression), and the top-customer balance subtracted payments
 * of already settled receivables. The same query existed for suppliers.
 *
 * The isolation test switches tenants, so no wrapping transaction and dedicated tenants
 * (same reasoning as QueueDisplayCrossTenantTest); each test starts from empty tables.
 */
class ReceivableAgingTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['aging-b', 'aging-a'] as $slug) {
            $this->createBareTenant($slug);
            $this->actingInTenant($slug);
            Receivable::query()->delete();
            Customer::query()->delete();
            Payable::query()->delete();
            Supplier::query()->delete();
        }
    }

    public function test_aging_page_answers_on_postgresql(): void
    {
        $customer = $this->customer('Budi');
        $this->receivable($customer, total: 100000, paid: 0, status: 'unpaid');

        $this->asReceivablesUser()->getJson(route('receivables.aging'))
            ->assertOk()
            ->assertJsonPath('top_customers.0.name', $customer->name)
            ->assertJsonPath('top_customers.0.remaining', 100000)
            ->assertJsonStructure(['aging_summary', 'top_customers', 'collection_rate']);
    }

    public function test_top_customers_count_only_unpaid_receivables_and_sort_by_balance(): void
    {
        $mixed = $this->customer('Campuran');
        $this->receivable($mixed, total: 100000, paid: 100000, status: 'paid');
        $this->receivable($mixed, total: 100000, paid: 0, status: 'unpaid');

        $partial = $this->customer('Sebagian');
        $this->receivable($partial, total: 300000, paid: 50000, status: 'partial');

        $settled = $this->customer('Lunas');
        $this->receivable($settled, total: 80000, paid: 80000, status: 'paid');

        $this->customer('Tanpa Piutang');

        $top = app(ReceivableService::class)->getTopCustomersByReceivable();

        $this->assertSame([$partial->name, $mixed->name], $top->pluck('name')->all());
        $this->assertEquals(250000, $top[0]['remaining']);
        $this->assertEquals(100000, $top[1]['remaining']);
        $this->assertEquals(100000, $top[1]['total_receivable']);
        $this->assertEquals(0, $top[1]['total_paid']);
    }

    public function test_top_customers_respect_the_limit(): void
    {
        foreach ([10000, 30000, 20000] as $total) {
            $this->receivable($this->customer('C'.$total), total: $total, paid: 0, status: 'unpaid');
        }

        $top = app(ReceivableService::class)->getTopCustomersByReceivable(2);

        $this->assertEquals([30000, 20000], $top->pluck('remaining')->all());
    }

    public function test_no_receivables_gives_an_empty_list(): void
    {
        $this->customer('Kosong');

        $this->asReceivablesUser()->getJson(route('receivables.aging'))
            ->assertOk()
            ->assertJsonCount(0, 'top_customers');
    }

    public function test_top_suppliers_follow_the_same_rules(): void
    {
        $mixed = Supplier::create(['name' => 'Supplier Campuran']);
        $this->payable($mixed, total: 200000, paid: 200000, status: 'paid');
        $this->payable($mixed, total: 50000, paid: 0, status: 'unpaid');

        $partial = Supplier::create(['name' => 'Supplier Sebagian']);
        $this->payable($partial, total: 400000, paid: 100000, status: 'partial');

        Supplier::create(['name' => 'Supplier Tanpa Hutang']);

        $top = app(PayableAgingService::class)->getTopSuppliersByPayable();

        $this->assertSame(['Supplier Sebagian', 'Supplier Campuran'], $top->pluck('name')->all());
        $this->assertEquals([300000, 50000], $top->pluck('remaining')->all());
    }

    public function test_another_tenants_receivables_are_not_counted(): void
    {
        $this->actingInTenant('aging-b');
        $foreign = $this->customer('Asing');
        $this->receivable($foreign, total: 900000, paid: 0, status: 'unpaid');

        $this->actingInTenant('aging-a');
        $local = $this->customer('Lokal');
        $this->receivable($local, total: 10000, paid: 0, status: 'unpaid');

        $this->asReceivablesUser()->getJson(route('receivables.aging'))
            ->assertOk()
            ->assertJsonCount(1, 'top_customers')
            ->assertJsonPath('top_customers.0.name', $local->name);
    }

    private function customer(string $name): Customer
    {
        return Customer::create([
            'name' => $name.' '.Str::random(4),
            'no_telp' => '0812'.random_int(100000, 999999),
            'address' => 'Jl. Test',
        ]);
    }

    private function receivable(Customer $customer, float $total, float $paid, string $status): Receivable
    {
        return Receivable::create([
            'customer_id' => $customer->id,
            'invoice' => 'INV-'.Str::upper(Str::random(8)),
            'total' => $total,
            'paid' => $paid,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => $status,
        ]);
    }

    private function payable(Supplier $supplier, float $total, float $paid, string $status): Payable
    {
        return Payable::create([
            'supplier_id' => $supplier->id,
            'document_number' => 'PO-'.Str::upper(Str::random(8)),
            'total' => $total,
            'paid' => $paid,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => $status,
        ]);
    }

    private function asReceivablesUser(): static
    {
        Permission::findOrCreate('receivables-access', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create();
        $user->givePermissionTo('receivables-access');

        return $this->actingAs($user);
    }
}
