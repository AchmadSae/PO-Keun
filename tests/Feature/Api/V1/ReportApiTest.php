<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** P7-06.7 (#150): the reports and the dashboard over /api/v1 show the figures of the old pages. */
class ReportApiTest extends TestCase
{
    private const PERMISSIONS = ['dashboard-access', 'reports-access', 'profits-access', 'retail-reports-access'];

    private User $user;

    private Outlet $branch;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');
        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $this->customer = Customer::create(['name' => 'Budi', 'no_telp' => '6281200001', 'address' => 'x']);
        $category = Category::create(['name' => 'Kat '.Str::random(5), 'description' => 'x', 'image' => 'c.png']);
        $product = Product::create(['category_id' => $category->id, 'barcode' => 'R-1', 'sku' => 'R-1', 'title' => 'Kaos', 'buy_price' => 600, 'sell_price' => 1000, 'stock' => 5]);

        $this->sale($product, 'A-1', Outlet::default(), 2, 2, $this->customer);
        $this->sale($product, 'A-2', Outlet::default(), 3, 10);
        $this->sale($product, 'A-3', Outlet::default(), 9, 2, status: 'pending');
        $this->sale($product, 'B-1', $this->branch, 5, 2);
        $this->actingAs($this->user);
    }

    public function test_the_figures_equal_those_of_the_old_pages_for_the_same_filters(): void
    {
        $admin = User::factory()->create()->assignRole(Role::findOrCreate('super-admin', 'web'));
        $period = ['start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->toDateString()];
        $revenue = [];

        foreach ([[], $period, ['customer_id' => $this->customer->id], ['cashier_id' => $this->user->id], ['outlet' => 'all'], ['outlet' => 'all', ...$period]] as $filters) {
            $query = Arr::query($filters);
            $this->actingAs(isset($filters['outlet']) ? $admin : $this->user);

            $sales = $this->page("/dashboard/reports/sales?{$query}");
            $this->assertEquals($sales['summary'], $this->getJson("/api/v1/reports/sales?{$query}")->assertOk()->json('data'));
            $rows = $this->getJson("/api/v1/reports/sales/transactions?{$query}")->assertOk()->assertJsonPath('meta.total', $sales['transactions']['total']);
            $this->assertSame(array_column($sales['transactions']['data'], 'invoice'), array_column($rows->json('data'), 'invoice'));
            $this->assertEquals($sales['summary']['revenue_total'], array_sum(array_column($rows->json('data'), 'grand_total')));
            $this->assertEquals($sales['summary']['profit_total'], array_sum(array_column($rows->json('data'), 'total_profit')));

            $profit = $this->page("/dashboard/reports/profits?{$query}");
            $this->assertEquals($profit['summary'], $this->getJson("/api/v1/reports/profits?{$query}")->assertOk()->json('data'));
            $this->getJson("/api/v1/reports/profits/transactions?{$query}")->assertOk()->assertJsonPath('meta.total', $profit['transactions']['total']);

            $insights = $this->page("/dashboard/reports/insights?{$query}");
            foreach ($this->getJson("/api/v1/reports/insights?{$query}")->assertOk()->json('data') as $key => $value) {
                $this->assertEquals($insights[Str::camel($key)], $value, $key);
            }

            $retail = $this->page("/dashboard/reports/retail?{$query}");
            $api = $this->getJson("/api/v1/reports/retail?{$query}")->assertOk();
            $this->assertEquals([$retail['summary'], $retail['outletComparison']], [$api->json('data.summary'), $api->json('data.outlet_comparison')]);
            $this->assertEquals($retail['skuRows']['data'], $this->getJson("/api/v1/reports/retail/items?{$query}")->assertOk()->json('data'));

            $home = $this->page('/dashboard?'.Arr::query(Arr::only($filters, 'outlet')));
            foreach ($this->getJson('/api/v1/dashboard?'.Arr::query(Arr::only($filters, 'outlet')))->assertOk()->json('data') as $key => $value) {
                $this->assertEquals($home[Str::camel($key)], $value, $key);
            }
            $revenue[] = $sales['summary']['revenue_total'];
        }

        // Known totals, so that the comparison is not one of empty reports.
        $this->assertSame([5000, 2000, 2000, 5000, 10000, 7000], $revenue);
    }

    public function test_reports_cover_the_current_outlet_only(): void
    {
        // Asking for every outlet changes nothing for someone who is not a super-admin.
        foreach (['', '?outlet=all'] as $query) {
            $this->getJson("/api/v1/reports/sales{$query}")->assertOk()->assertJsonPath('data.revenue_total', 5000);
            $this->getJson("/api/v1/reports/profits{$query}")->assertOk()->assertJsonPath('data.profit_total', 2000);
            $this->getJson("/api/v1/reports/retail{$query}")->assertOk()->assertJsonPath('data.summary.revenue_total', 5000)->assertJsonPath('data.outlet_comparison', []);
            $this->getJson("/api/v1/dashboard{$query}")->assertOk()->assertJsonPath('data.total_revenue', 5000);
        }
        $this->getJson('/api/v1/reports/sales/transactions?invoice=b-1')->assertOk()->assertJsonPath('meta.total', 0);

        $this->branch->users()->attach($this->user->id);
        $this->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id]);
        $this->getJson('/api/v1/reports/sales/transactions?invoice=b-1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.outlet.id', $this->branch->id);
        $this->getJson('/api/v1/reports/sales')->assertOk()->assertJsonPath('data.revenue_total', 5000)->assertJsonPath('data.orders_count', 1);
    }

    public function test_dates_are_checked(): void
    {
        foreach (['reports/sales', 'reports/sales/transactions', 'reports/profits', 'reports/insights', 'reports/retail', 'reports/retail/items'] as $report) {
            $this->getJson("/api/v1/{$report}?start_date=2027-02-01&end_date=2027-01-01")->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['end_date']]);
            $this->getJson("/api/v1/{$report}?start_date=kemarin")->assertStatus(422)->assertJsonStructure(['errors' => ['start_date']]);
            $this->getJson("/api/v1/{$report}?end_date=2027-01-01")->assertOk();
        }
    }

    public function test_every_report_needs_its_permission_and_capability(): void
    {
        $this->getJson('/api/v1/reports/options')->assertOk()->assertJsonPath('data.can_see_all_outlets', false);
        $this->getJson('/api/v1/customers/options')->assertOk();

        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb');
        $this->getJson('/api/v1/reports/retail')->assertForbidden()->assertJsonPath('code', 'capability_unavailable');

        $this->actingAs(User::factory()->create()->givePermissionTo('reports-access'));
        $this->getJson('/api/v1/reports/profits')->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->actingAs(User::factory()->create());
        foreach (['reports/options', 'reports/sales', 'reports/sales/transactions', 'reports/insights', 'reports/profits/transactions', 'dashboard'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden();
        }
    }

    /** The props of an old page, as its React component gets them. */
    private function page(string $url): array
    {
        $props = [];
        $this->get($url)->assertOk()->assertInertia(function ($page) use (&$props) {
            $props = json_decode(json_encode($page->toArray()['props']), true);
        });

        return $props;
    }

    private function sale(Product $product, string $invoice, Outlet $outlet, int $qty, int $daysAgo, ?Customer $customer = null, string $status = 'paid'): void
    {
        $sale = Transaction::create([
            'outlet_id' => $outlet->id, 'customer_id' => $customer?->id, 'cashier_id' => $this->user->id, 'invoice' => $invoice, 'cash' => $qty * 1000, 'change' => 0,
            'discount' => 0, 'grand_total' => $qty * 1000, 'payment_method' => 'cash', 'payment_status' => $status,
        ]);
        $sale->details()->create(['product_id' => $product->id, 'qty' => $qty, 'price' => $qty * 1000, 'product_title' => 'Kaos']);
        $sale->profits()->create(['total' => $qty * 400]);
        DB::table('transactions')->where('id', $sale->id)->update(['created_at' => now()->subDays($daysAgo)]);
    }
}
