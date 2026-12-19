<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P4-02 (#35): modifier group CRUD in the dashboard, behind capability:fnb.modifier.manage
 * and the modifiers-* permissions, with an audit trail.
 */
class ModifierGroupDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'modifiers-access', 'modifiers-create', 'modifiers-update', 'modifiers-delete'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_authorized_user_can_create_a_modifier_group_with_modifiers_and_products(): void
    {
        $user = $this->userWith(['modifiers-access', 'modifiers-create']);
        $product = $this->product('Es Teh');

        $response = $this->actingAs($user)->post(route('modifier-groups.store'), [
            'name' => 'Level Gula',
            'min_select' => 1,
            'max_select' => 1,
            'is_required' => true,
            'modifiers' => [
                ['name' => 'Normal', 'price_delta' => 0, 'is_active' => true],
                ['name' => 'Tanpa Gula', 'price_delta' => 0, 'is_active' => true],
            ],
            'product_ids' => [$product->id],
        ]);

        $response->assertRedirect(route('modifier-groups.index'));
        $this->assertDatabaseHas('modifier_groups', ['name' => 'Level Gula', 'min_select' => 1, 'max_select' => 1, 'is_required' => true]);
        $group = ModifierGroup::where('name', 'Level Gula')->sole();
        $this->assertSame(2, $group->modifiers()->count());
        $this->assertTrue($group->products()->whereKey($product->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['event' => 'modifier_group.created', 'module' => 'modifiers']);
    }

    public function test_modifier_group_dashboard_requires_the_permission(): void
    {
        $user = $this->userWith(['dashboard-access']);

        $this->actingAs($user)->get(route('modifier-groups.index'))->assertForbidden();
    }

    public function test_modifier_group_dashboard_requires_the_capability_a_retail_profile_does_not_have(): void
    {
        $user = $this->userWith(['modifiers-access']);

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store', ['fnb', 'retail_store']);

        $this->actingAs($user)->get(route('modifier-groups.index'))->assertForbidden();
    }

    public function test_updating_a_group_replaces_its_modifiers(): void
    {
        $user = $this->userWith(['modifiers-access', 'modifiers-update']);
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => 0, 'max_select' => 3, 'is_required' => false]);
        $group->modifiers()->create(['name' => 'Boba', 'price_delta' => 3000, 'is_active' => true]);

        $this->actingAs($user)->put(route('modifier-groups.update', $group), [
            'name' => 'Topping',
            'min_select' => 0,
            'max_select' => 2,
            'modifiers' => [
                ['name' => 'Jelly', 'price_delta' => 2000, 'is_active' => true],
            ],
            'product_ids' => [],
        ])->assertRedirect(route('modifier-groups.index'));

        $group->refresh();
        $this->assertSame(1, $group->modifiers()->count());
        $this->assertSame('Jelly', $group->modifiers()->sole()->name);
        $this->assertSame(2, $group->max_select);
    }

    public function test_deleting_a_group_removes_its_modifiers(): void
    {
        $user = $this->userWith(['modifiers-access', 'modifiers-delete']);
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => 0, 'max_select' => 3, 'is_required' => false]);
        $modifier = $group->modifiers()->create(['name' => 'Boba', 'price_delta' => 3000, 'is_active' => true]);

        $this->actingAs($user)->delete(route('modifier-groups.destroy', $group))->assertRedirect();

        $this->assertDatabaseMissing('modifier_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('modifiers', ['id' => $modifier->id]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function product(string $title): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => $title, 'description' => $title, 'buy_price' => 8000, 'sell_price' => 15000, 'stock' => 20,
        ]);
    }
}
