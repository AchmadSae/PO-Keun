<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerCampaign;
use App\Domain\Core\Customer\Models\CustomerCampaignLog;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.6 (#149): customer endpoints never reach another tenant's records. Switches tenants, so
 * dedicated tenants without a wrapping transaction (like CatalogApiTenantIsolationTest).
 */
class CustomerApiTenantIsolationTest extends TestCase
{
    private const ID = 900001;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('customer-api-b');
        $this->createBareTenant('customer-api-a');

        // Every record of tenant B has an id that does not exist in tenant A.
        app(TenantProfileAssigner::class)->assign($this->actingInTenant('customer-api-b'), 'retail_store');
        $id = self::ID;
        foreach ([
            new Customer(['name' => 'Asing', 'no_telp' => '6281299999', 'address' => 'x']),
            new CustomerVoucher(['customer_id' => $id, 'code' => 'ASING', 'name' => 'Asing', 'discount_type' => 'fixed_amount', 'discount_value' => 1, 'is_active' => true]),
            new CustomerSegment(['name' => 'Asing', 'slug' => 'asing', 'type' => 'manual', 'is_active' => true]),
            new CustomerCampaign(['name' => 'Asing', 'type' => 'promo_broadcast', 'status' => 'draft', 'channel' => 'internal']),
            new CustomerCampaignLog(['customer_campaign_id' => $id, 'customer_id' => $id, 'channel' => 'internal', 'status' => 'ready_to_send']),
            new Receivable(['outlet_id' => Outlet::default()->id, 'customer_id' => $id, 'invoice' => 'ASING', 'total' => 1000, 'paid' => 0, 'status' => 'unpaid']),
        ] as $record) {
            $record->forceFill(['id' => $id])->save();
        }

        app(TenantProfileAssigner::class)->assign($this->actingInTenant('customer-api-a'), 'retail_store');
        $permissions = [
            'customers-access', 'customers-edit', 'customers-delete', 'customer-vouchers-access', 'customer-vouchers-create', 'customer-vouchers-update', 'customer-vouchers-delete',
            'customer-segments-access', 'customer-segments-update', 'customer-segments-delete', 'crm-campaigns-access', 'crm-campaigns-create', 'crm-campaigns-update', 'crm-campaigns-delete',
            'receivables-access', 'receivables-pay',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));

        $customer = ['name' => 'X', 'no_telp' => '6281299999', 'address' => 'x'];
        $voucher = ['customer_id' => $id, 'name' => 'x', 'discount_type' => 'fixed_amount', 'discount_value' => 1];
        $own = Customer::create($customer);
        foreach ([
            ['GET', "customers/{$id}"], ['PUT', "customers/{$id}", [...$customer, 'no_telp' => '6281288888']], ['DELETE', "customers/{$id}"], ['GET', "customers/{$id}/history"],
            ['PUT', "customers/{$id}/membership", ['active' => true]], ['PUT', "customers/{$id}/segments", ['segment_ids' => []]],
            ['GET', "customer-vouchers/{$id}"], ['PUT', "customer-vouchers/{$id}", [...$voucher, 'customer_id' => $own->id]], ['DELETE', "customer-vouchers/{$id}"],
            ['GET', "customer-segments/{$id}"], ['PUT', "customer-segments/{$id}", ['name' => 'x', 'type' => 'manual']], ['DELETE', "customer-segments/{$id}"],
            ['GET', "customer-segments/{$id}/members"], ['POST', "customer-segments/{$id}/members", ['customer_id' => $own->id]], ['DELETE', "customer-segments/{$id}/members/{$own->id}"],
            ['GET', "crm-campaigns/{$id}"], ['PUT', "crm-campaigns/{$id}", ['name' => 'x', 'type' => 'promo_broadcast', 'channel' => 'internal']], ['DELETE', "crm-campaigns/{$id}"],
            ['GET', "crm-campaigns/{$id}/logs"], ['POST', "crm-campaigns/{$id}/process"], ['POST', "crm-campaigns/{$id}/cancel"], ['POST', "crm-campaign-logs/{$id}/mark-sent"], ['POST', "crm-campaign-logs/{$id}/skip"],
            ['GET', "receivables/{$id}"], ['POST', "receivables/{$id}/pay", ['amount' => 1, 'paid_at' => '2027-01-01', 'method' => 'cash']],
            ['PATCH', "receivables/{$id}/collection-notes"], ['POST', "receivables/{$id}/share-campaign"], ['GET', "documents/receivables/{$id}"],
        ] as $call) {
            $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [])->assertStatus(404)->assertJsonPath('code', 'not_found');
        }

        // The phone number and the code are free here, and the other customer is not known here.
        $this->postJson('/api/v1/customer-vouchers', $voucher)->assertStatus(422)->assertJsonStructure(['errors' => ['customer_id']]);
        $this->getJson("/api/v1/receivables/customer-statement?customer_id={$id}")->assertStatus(422);
        $this->getJson('/api/v1/customers')->assertOk()->assertJsonPath('meta.total', 1);
        foreach (['customer-vouchers', 'crm-campaigns', 'receivables'] as $list) {
            $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
        }

        $this->actingInTenant('customer-api-b');
        $this->assertSame(
            ['Asing', 'Asing', 'Asing', 'draft', 'ready_to_send', 0.0],
            [Customer::sole()->name, CustomerVoucher::sole()->name, CustomerSegment::sole()->name, CustomerCampaign::sole()->status, CustomerCampaignLog::sole()->status, Receivable::sole()->paid]
        );
    }
}
