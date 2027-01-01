<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Models\Subscription;
use App\Models\User;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Tests\TestCase;

/** P7-06.2 (#145): the first data of the client, outlets, subscription state and the shared response shapes. */
class BootstrapApiTest extends TestCase
{
    public function test_me_lists_what_the_client_needs(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('transactions-access', 'web');
        $user->givePermissionTo('transactions-access');
        CashierShift::create([
            'user_id' => $user->id, 'opened_by' => $user->id, 'outlet_id' => Outlet::default()->id,
            'opening_cash' => 50000, 'opened_at' => now(), 'status' => 'open',
        ]);

        $this->actingAs($user)->get('/api/v1/me')->assertOk()
            ->assertJsonPath('data.permissions', ['transactions-access'])
            ->assertJsonPath('data.is_super_admin', false)
            ->assertJsonPath('data.current_outlet.id', Outlet::default()->id)
            ->assertJsonPath('data.active_shift.opening_cash', 50000)
            ->assertJsonPath('data.subscription.grants', true)
            ->assertJsonPath('data.subscription.invoice', null)
            ->assertJsonStructure(['data' => ['capabilities', 'business_profile', 'outlets' => [['id', 'code', 'name']], 'store' => ['name']]]);
    }

    public function test_only_assigned_outlets_can_be_chosen_and_their_data_is_separate(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $other = Outlet::create(['code' => 'LAIN', 'name' => 'Lain']);
        $user = User::factory()->create();
        $branch->users()->attach($user);
        Outlet::default()->users()->attach($user);

        // Out of stock at the branch only.
        $category = Category::create(['name' => 'Menu', 'description' => 'Menu', 'image' => 'c.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::random(8), 'sku' => 'S-'.Str::random(8),
            'title' => 'Habis di Cabang', 'description' => 'x', 'buy_price' => 1000, 'sell_price' => 2000, 'stock' => 5,
        ]);
        ProductOutletSetting::create(['product_id' => $product->id, 'outlet_id' => $branch->id, 'stock' => 0, 'available' => true]);

        $this->actingAs($user)->get('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data.low_stock');

        $this->post('/api/v1/outlets/switch', ['outlet_id' => $other->id])->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->post('/api/v1/outlets/switch', ['outlet_id' => $branch->id])->assertOk()->assertJsonPath('data.current_outlet.id', $branch->id);

        $this->get('/api/v1/me')->assertJsonPath('data.current_outlet.id', $branch->id);
        $this->get('/api/v1/notifications')->assertJsonPath('data.low_stock.0.product_id', $product->id)->assertJsonPath('data.low_stock.0.stock', 0);

        $this->post('/api/v1/notifications/low-stock/read-all')->assertNoContent();
        $this->get('/api/v1/notifications')->assertJsonCount(0, 'data.low_stock');
    }

    public function test_a_suspended_subscription_is_a_code_not_a_redirect(): void
    {
        Subscription::where('tenant_id', 'test-a')->update(['status' => 'suspended']);
        $this->actingAs(User::factory()->create());

        $this->get('/api/v1/notifications')->assertStatus(403)->assertJsonPath('code', 'subscription_inactive');
        $this->get('/api/v1/me')->assertOk()->assertJsonPath('data.subscription.status', 'suspended')->assertJsonPath('data.subscription.grants', false);
        $this->get('/api/v1/profile')->assertOk();
    }

    public function test_profile_and_regions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->patch('/api/v1/profile', ['name' => 'Nama Baru', 'email' => ''])->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        $this->patch('/api/v1/profile', ['name' => 'Nama Baru', 'email' => $user->email])->assertOk()->assertJsonPath('data.name', 'Nama Baru');

        $this->get('/api/v1/regions/provinces')->assertOk()->assertJsonStructure(['data']);
        $this->get('/api/v1/regions/regencies')->assertStatus(422)->assertJsonStructure(['errors' => ['province_id']]);
    }

    /** The codes no endpoint of this card can produce yet, through the same middleware group. */
    public function test_error_codes_of_the_shared_middleware(): void
    {
        $stack = ['api.v1', InitializeTenancyByDomain::class, 'auth', 'outlet'];
        Route::middleware([...$stack, 'permission:users-access'])->get('api/v1/_test/permission', fn () => 'ok');
        Route::middleware([...$stack, 'capability:retail.variant.manage'])->get('api/v1/_test/capability', fn () => 'ok');
        Route::middleware([...$stack, 'step_up'])->get('api/v1/_test/step-up', fn () => 'ok');
        Route::middleware([...$stack, 'active_shift'])->get('api/v1/_test/shift', fn () => 'ok');
        Route::middleware($stack)->get('api/v1/_test/broken', fn () => throw new \RuntimeException('rahasia internal'));
        Route::middleware($stack)->get('api/v1/_test/users', fn (Request $request) => Pagination::collection(User::query()->orderBy('id'), $request, JsonResource::class));
        Permission::findOrCreate('users-access', 'web');
        User::factory()->count(3)->create();
        $this->actingAs(User::factory()->create());

        $this->get('/api/v1/_test/permission')->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->get('/api/v1/_test/capability')->assertStatus(403)->assertJsonPath('code', 'capability_unavailable');
        $this->get('/api/v1/_test/step-up')->assertStatus(423)->assertJsonPath('code', 'password_confirmation_required');
        $this->get('/api/v1/_test/shift')->assertStatus(422)->assertJsonPath('code', 'shift_required');
        $this->get('/api/v1/tidak-ada')->assertStatus(404)->assertJsonPath('code', 'not_found');

        config(['app.debug' => true]);
        $this->get('/api/v1/_test/broken')->assertStatus(500)->assertJsonPath('code', 'server_error')->assertDontSee('rahasia internal');

        $this->get('/api/v1/_test/users?per_page=2&page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonStructure(['links']);
        $this->get('/api/v1/_test/users?per_page=101')->assertStatus(422);
    }
}
