<?php

namespace Tests\Feature\Core\Catalog;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P3-13 (#69): the rule preview uses the products the rule targets, and every
 * sample product is its own preview line.
 */
class PricingRulePreviewTargetTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'pricing-rules-access', 'guard_name' => 'web']);
        $this->user = User::factory()->create();
        $this->user->givePermissionTo('pricing-rules-access');
    }

    public function test_a_product_rule_previews_that_product(): void
    {
        // Titles starting with "A" would be the first three products the old code fell back to.
        $this->product('A Satu');
        $this->product('A Dua');
        $this->product('A Tiga');
        $target = $this->product('Z Target');

        $items = $this->preview([
            'target_type' => PricingRule::TARGET_PRODUCT,
            'product_id' => $target->id,
        ]);

        $this->assertSame([$target->id], array_column($items, 'product_id'));
    }

    public function test_a_category_rule_previews_products_of_that_category_only(): void
    {
        $this->product('A Lain');
        $category = Category::create(['name' => 'Target '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);
        $inCategory = [
            $this->product('Y Satu', $category)->id,
            $this->product('Y Dua', $category)->id,
        ];

        $items = $this->preview([
            'target_type' => PricingRule::TARGET_CATEGORY,
            'category_id' => $category->id,
        ]);

        $productIds = array_column($items, 'product_id');
        sort($productIds);
        sort($inCategory);
        $this->assertSame($inCategory, $productIds);
    }

    public function test_an_all_products_rule_previews_three_separate_lines(): void
    {
        foreach (['A Satu', 'A Dua', 'A Tiga', 'A Empat'] as $title) {
            $this->product($title);
        }

        $items = $this->preview(['target_type' => PricingRule::TARGET_ALL]);

        $this->assertCount(3, $items);
        $this->assertCount(3, array_unique(array_column($items, 'product_id')));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function preview(array $target): array
    {
        $response = $this->actingAs($this->user)->postJson(route('pricing-rules.preview'), [
            'name' => 'Preview Target',
            'kind' => PricingRule::KIND_STANDARD_DISCOUNT,
            'is_active' => true,
            'priority' => 1,
            'customer_scope' => PricingRule::SCOPE_ALL,
            'discount_type' => PricingRule::TYPE_PERCENTAGE,
            'discount_value' => 10,
            ...$target,
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        return array_values($response->json('data.items'));
    }

    private function product(string $title, ?Category $category = null): Product
    {
        $category ??= Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => $title,
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => 60000,
            'stock' => 25,
        ]);
    }
}
