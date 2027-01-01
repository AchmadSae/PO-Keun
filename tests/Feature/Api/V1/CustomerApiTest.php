<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.6 (#149): customers, members, vouchers, segments and campaigns over /api/v1. */
class CustomerApiTest extends TestCase
{
    private const PERMISSIONS = [
        'dashboard-access', 'transactions-access', 'customers-access', 'customers-create', 'customers-edit', 'customers-delete',
        'customer-vouchers-access', 'customer-vouchers-create', 'customer-vouchers-update', 'customer-vouchers-delete',
        'customer-segments-access', 'customer-segments-create', 'customer-segments-update', 'customer-segments-delete',
        'crm-campaigns-access', 'crm-campaigns-create', 'crm-campaigns-update', 'crm-campaigns-delete', 'crm-reminders-access',
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->actingAs($this->user);
    }

    public function test_a_customer_is_created_changed_found_and_deleted(): void
    {
        $id = $this->postJson('/api/v1/customers', $this->data('Budi', '6281200001'))
            ->assertCreated()->assertJsonPath('data.no_telp', '6281200001')->assertJsonPath('data.is_loyalty_member', false)->assertJsonPath('data.province', null)->json('data.id');

        $this->putJson("/api/v1/customers/{$id}", $this->data('Budi Santoso', '6281200001'))->assertOk()->assertJsonPath('data.name', 'Budi Santoso');
        foreach (['santoso', '81200001'] as $term) {
            $this->getJson("/api/v1/customers?search={$term}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
            $this->getJson("/api/v1/customers/options?search={$term}")->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonMissingPath('data.0.address');
        }

        $this->deleteJson("/api/v1/customers/{$id}")->assertNoContent();
        $this->getJson("/api/v1/customers/{$id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_a_phone_number_is_used_once_and_has_only_digits(): void
    {
        $this->postJson('/api/v1/customers', $this->data('Budi', '6281200001'))->assertCreated();
        $this->postJson('/api/v1/customers', $this->data('Ani', '6281200001'))->assertStatus(422)->assertJsonStructure(['errors' => ['no_telp']]);
        // Answered 500 before: the column is a bigint.
        $this->postJson('/api/v1/customers', $this->data('Ani', '+62 812'))->assertStatus(422)->assertJsonStructure(['errors' => ['no_telp']]);
        $this->postJson('/dashboard/customers/store-ajax', $this->data('Ani', '+62 812'))->assertStatus(422);
        $this->assertSame(1, Customer::count());
    }

    public function test_a_member_is_deactivated_and_gets_the_same_code_back(): void
    {
        $id = $this->postJson('/api/v1/customers', [...$this->data('Citra', '6281200002'), 'is_loyalty_member' => true, 'loyalty_tier' => 'gold'])
            ->assertCreated()->assertJsonPath('data.loyalty_tier', 'gold')->json('data.id');
        $code = Customer::findOrFail($id)->member_code;
        $this->assertNotNull($code);

        // Leaving the membership out of a change does not end it.
        $this->putJson("/api/v1/customers/{$id}", $this->data('Citra', '6281200002'))->assertOk()->assertJsonPath('data.is_loyalty_member', true)->assertJsonPath('data.loyalty_tier', 'gold');

        $this->putJson("/api/v1/customers/{$id}/membership", ['active' => false])->assertOk()->assertJsonPath('data.is_loyalty_member', false)->assertJsonPath('data.member_code', $code);
        $this->getJson('/api/v1/members?status=active')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/members?status=inactive')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/members/summary')->assertOk()->assertJsonPath('data.total_members', 1)->assertJsonPath('data.active_members', 0);

        $this->putJson("/api/v1/customers/{$id}/membership", ['active' => true])->assertOk()->assertJsonPath('data.member_code', $code)->assertJsonPath('data.loyalty_tier', 'gold');
        $this->putJson("/api/v1/customers/{$id}/membership", ['active' => true, 'loyalty_tier' => 'salah'])->assertStatus(422);
        $this->getJson('/api/v1/members?tier=gold')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/members/tiers')->assertOk()->assertJsonPath('data.0.value', 'regular');
    }

    public function test_history_is_of_the_current_outlet_and_a_customer_with_sales_is_kept(): void
    {
        $customer = $this->customer();
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        foreach ([[Outlet::default()->id, 10000], [$branch->id, 7000]] as $i => [$outlet, $total]) {
            Transaction::create([
                'outlet_id' => $outlet, 'customer_id' => $customer->id, 'cashier_id' => $this->user->id, 'invoice' => "TRX-{$i}", 'cash' => $total, 'change' => 0,
                'discount' => 0, 'grand_total' => $total, 'payment_method' => 'cash', 'payment_status' => 'paid',
            ]);
        }

        $this->getJson("/api/v1/customers/{$customer->id}/history")->assertOk()
            ->assertJsonPath('data.stats.total_spent', 10000)->assertJsonCount(1, 'data.recent_transactions')->assertJsonPath('data.recent_transactions.0.invoice', 'TRX-0');

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertStatus(422)->assertJsonStructure(['errors' => ['customer']]);
        // The dashboard used to answer 500 here.
        $this->from('/dashboard/customers')->delete("/dashboard/customers/{$customer->id}")->assertRedirect('/dashboard/customers')->assertSessionHas('error');
        // Also when the only sale is at another outlet.
        Transaction::query()->where('invoice', 'TRX-0')->delete();
        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertStatus(422);
        $this->assertTrue($customer->exists());

        $sale = Transaction::withoutOutletScope()->where('outlet_id', $branch->id)->sole();
        $this->postJson("/api/v1/transactions/{$sale->id}/share-campaign")->assertNotFound();
        foreach ([Outlet::default(), $branch] as $outlet) {
            $outlet->users()->attach($this->user->id);
        }
        $this->withSession([ResolveCurrentOutlet::SESSION_KEY => $branch->id])->postJson("/api/v1/transactions/{$sale->id}/share-campaign")
            ->assertCreated()->assertJsonPath('data.type', 'invoice_share')->assertJsonPath('data.logs_count', 1);
    }

    public function test_a_voucher_is_managed_with_an_audit_trail(): void
    {
        $customer = $this->customer();
        $data = ['customer_id' => $customer->id, 'name' => 'Ulang tahun', 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true];

        $id = $this->postJson('/api/v1/customer-vouchers', $data)->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $code = CustomerVoucher::findOrFail($id)->code;
        $this->assertStringStartsWith('VCR-', $code);

        // More than 100% was accepted before, here and on the dashboard.
        $this->putJson("/api/v1/customer-vouchers/{$id}", [...$data, 'discount_value' => 150])->assertStatus(422)->assertJsonStructure(['errors' => ['discount_value']]);
        $this->postJson('/dashboard/customer-vouchers', [...$data, 'code' => 'X', 'discount_value' => 150])->assertStatus(422);
        $this->postJson('/api/v1/customer-vouchers', [...$data, 'code' => $code])->assertStatus(422)->assertJsonStructure(['errors' => ['code']]);

        $this->putJson("/api/v1/customer-vouchers/{$id}", [...$data, 'code' => $code, 'discount_type' => 'fixed_amount', 'discount_value' => 5000])
            ->assertOk()->assertJsonPath('data.code', $code)->assertJsonPath('data.discount_value', 5000);
        $this->getJson('/api/v1/customer-vouchers?status=active&search=ulang')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/customer-vouchers/{$id}")->assertOk()->assertJsonPath('data.customer.id', $customer->id);
        $this->deleteJson("/api/v1/customer-vouchers/{$id}")->assertNoContent();
        $this->assertSame(
            ['customer_voucher.created', 'customer_voucher.updated', 'customer_voucher.deleted'],
            AuditLog::where('module', 'customer_vouchers')->orderBy('id')->pluck('event')->all()
        );
    }

    public function test_segments_take_customers_by_hand_only_when_manual(): void
    {
        $customer = $this->customer();
        $manual = $this->postJson('/api/v1/customer-segments', ['name' => 'VIP', 'type' => 'manual', 'is_active' => true])->assertCreated()->json('data.id');
        $other = $this->postJson('/api/v1/customer-segments', ['name' => 'VIP', 'type' => 'manual', 'is_active' => true])->assertCreated()->json('data.id');
        $auto = $this->postJson('/api/v1/customer-segments', ['name' => 'Sering', 'type' => 'auto', 'is_active' => true, 'auto_rule_type' => 'spending', 'rule_config' => ['min_total_spent' => 1]])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/customer-segments/{$manual}/members", ['customer_id' => $customer->id])->assertCreated()->assertJsonPath('data.members_count', 1);
        $this->postJson("/api/v1/customer-segments/{$auto}/members", ['customer_id' => $customer->id])->assertStatus(422)->assertJsonStructure(['errors' => ['customer_segment']]);
        $this->getJson("/api/v1/customer-segments/{$manual}/members")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $customer->id);

        $this->putJson("/api/v1/customers/{$customer->id}/segments", ['segment_ids' => [$manual, $other]])->assertOk()->assertJsonCount(2, 'data.segments');
        $this->deleteJson("/api/v1/customer-segments/{$manual}/members/{$customer->id}")->assertNoContent();
        $this->getJson("/api/v1/customers/{$customer->id}")->assertOk()->assertJsonCount(1, 'data.segments')->assertJsonPath('data.segments.0.id', $other);

        $this->putJson("/api/v1/customer-segments/{$manual}", ['name' => 'Prioritas', 'type' => 'manual', 'is_active' => true])->assertOk()->assertJsonPath('data.name', 'Prioritas');
        $this->getJson('/api/v1/customer-segments?search=prioritas')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/customer-segments/options')->assertOk()->assertJsonFragment(['label' => 'Prioritas']);
        $this->deleteJson("/api/v1/customer-segments/{$manual}")->assertNoContent();
        $this->getJson("/api/v1/customer-segments/{$manual}")->assertNotFound();
    }

    public function test_a_campaign_reaches_its_audience_and_its_messages_are_marked(): void
    {
        $customer = $this->customer();
        $this->customer('Bukan member', '6281200099');
        $customer->update(['is_loyalty_member' => true, 'member_code' => 'M-1']);
        $data = ['name' => 'Promo', 'type' => 'promo_broadcast', 'channel' => 'whatsapp_link', 'message_template' => 'Halo {{name}}', 'audience_filters' => ['customer_type' => 'member']];

        $id = $this->postJson('/api/v1/crm-campaigns', [...$data, 'save_as_draft' => true])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.logs_count', 0)->json('data.id');
        $this->putJson("/api/v1/crm-campaigns/{$id}", [...$data, 'name' => 'Promo B'])->assertOk()->assertJsonPath('data.name', 'Promo B');
        $this->postJson("/api/v1/crm-campaigns/{$id}/process")->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.logs_count', 1);

        $log = $this->getJson("/api/v1/crm-campaigns/{$id}/logs")->assertOk()->assertJsonPath('data.0.customer.id', $customer->id)->assertJsonPath('data.0.message', 'Halo Budi')->json('data.0.id');
        $this->postJson("/api/v1/crm-campaign-logs/{$log}/skip")->assertOk()->assertJsonPath('data.status', 'skipped');
        $this->postJson("/api/v1/crm-campaign-logs/{$log}/mark-sent")->assertOk()->assertJsonPath('data.status', 'sent');

        $this->getJson('/api/v1/crm-campaigns/audience-options')->assertOk()->assertJsonStructure(['data' => ['customer_types', 'segment_options']]);
        $this->getJson('/api/v1/crm-campaigns?type=promo_broadcast')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/crm-reminders')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/v1/crm-campaigns/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->deleteJson("/api/v1/crm-campaigns/{$id}")->assertNoContent();
        $this->getJson("/api/v1/crm-campaigns/{$id}")->assertNotFound();
    }

    public function test_customer_data_needs_its_permission(): void
    {
        $id = $this->customer()->id;
        $calls = [
            ['GET', 'customers'], ['GET', 'customers/options'], ['POST', 'customers'], ['GET', "customers/{$id}"], ['PUT', "customers/{$id}"], ['DELETE', "customers/{$id}"],
            ['GET', "customers/{$id}/history"], ['PUT', "customers/{$id}/membership"], ['PUT', "customers/{$id}/segments"],
            ['GET', 'members'], ['GET', 'members/summary'], ['GET', 'customer-vouchers'], ['POST', 'customer-vouchers'],
            ['GET', 'customer-segments'], ['POST', 'customer-segments'], ['GET', 'crm-campaigns'], ['POST', 'crm-campaigns'], ['GET', 'crm-reminders'],
        ];
        $this->actingAs(User::factory()->create());
        foreach ($calls as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }

        // A cashier picks a customer at the POS without seeing the customer list.
        $this->actingAs(User::factory()->create()->givePermissionTo('transactions-access'));
        $this->getJson('/api/v1/customers/options')->assertOk();
        $this->getJson("/api/v1/customers/{$id}")->assertForbidden();
    }

    private function customer(string $name = 'Budi', string $phone = '6281200010'): Customer
    {
        return Customer::create($this->data($name, $phone));
    }

    private function data(string $name, string $phone): array
    {
        return ['name' => $name, 'no_telp' => $phone, 'address' => 'Jl. Uji 1'];
    }
}
