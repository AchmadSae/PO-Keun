<?php

namespace Tests\Feature\Core\Catalog;

use App\Domain\Core\Catalog\Models\PricingRule;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P3-14 (#73): a percentage discount above 100 is rejected, on the rule itself and
 * on each quantity break.
 */
class PricingRuleValidationTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pricing-rules-access', 'pricing-rules-create'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['pricing-rules-access', 'pricing-rules-create']);
    }

    public function test_a_percentage_above_100_is_rejected(): void
    {
        $this->actingAs($this->user)
            ->post(route('pricing-rules.store'), $this->rule(['discount_value' => 150]))
            ->assertSessionHasErrors('discount_value');

        $this->assertDatabaseMissing('pricing_rules', ['name' => 'Promo Persen']);
    }

    public function test_a_percentage_of_exactly_100_is_accepted(): void
    {
        $this->actingAs($this->user)
            ->post(route('pricing-rules.store'), $this->rule(['discount_value' => 100]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pricing_rules', ['name' => 'Promo Persen', 'discount_value' => 100]);
    }

    public function test_a_fixed_amount_above_100_is_still_accepted(): void
    {
        $this->actingAs($this->user)
            ->post(route('pricing-rules.store'), $this->rule([
                'discount_type' => PricingRule::TYPE_FIXED_AMOUNT,
                'discount_value' => 15000,
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_quantity_break_percentage_above_100_is_rejected(): void
    {
        $this->actingAs($this->user)
            ->post(route('pricing-rules.store'), $this->rule([
                'kind' => PricingRule::KIND_QTY_BREAK,
                'qty_breaks' => [
                    ['min_qty' => 5, 'discount_type' => PricingRule::TYPE_PERCENTAGE, 'discount_value' => 10],
                    ['min_qty' => 10, 'discount_type' => PricingRule::TYPE_PERCENTAGE, 'discount_value' => 150],
                ],
            ]))
            ->assertSessionHasErrors('qty_breaks.1.discount_value');

        $this->assertDatabaseMissing('pricing_rules', ['name' => 'Promo Persen']);
    }

    public function test_the_error_points_at_the_submitted_row_even_when_breaks_are_unsorted(): void
    {
        $this->actingAs($this->user)
            ->post(route('pricing-rules.store'), $this->rule([
                'kind' => PricingRule::KIND_QTY_BREAK,
                'qty_breaks' => [
                    ['min_qty' => 10, 'discount_type' => PricingRule::TYPE_PERCENTAGE, 'discount_value' => 150],
                    ['min_qty' => 5, 'discount_type' => PricingRule::TYPE_PERCENTAGE, 'discount_value' => 10],
                ],
            ]))
            ->assertSessionHasErrors('qty_breaks.0.discount_value')
            ->assertSessionDoesntHaveErrors('qty_breaks.1.discount_value');
    }

    public function test_the_preview_rejects_a_percentage_above_100_too(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('pricing-rules.preview'), $this->rule(['discount_value' => 150]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('discount_value');
    }

    private function rule(array $overrides): array
    {
        return [
            'name' => 'Promo Persen',
            'kind' => PricingRule::KIND_STANDARD_DISCOUNT,
            'is_active' => true,
            'priority' => 1,
            'target_type' => PricingRule::TARGET_ALL,
            'customer_scope' => PricingRule::SCOPE_ALL,
            'discount_type' => PricingRule::TYPE_PERCENTAGE,
            'discount_value' => 10,
            ...$overrides,
        ];
    }
}
