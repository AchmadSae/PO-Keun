<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.8 (#151): F&B endpoints, with or without a login, never reach another tenant's records.
 * Switches tenants, so dedicated tenants without a wrapping transaction.
 */
class FnbApiTenantIsolationTest extends TestCase
{
    private const ID = 900001;

    private const UUID = '11111111-1111-4111-8111-111111111111';

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('fnb-api-b');
        $this->createBareTenant('fnb-api-a');

        // Every record of tenant B has an id and a token that do not exist in tenant A.
        app(TenantProfileAssigner::class)->assign($this->actingInTenant('fnb-api-b'), 'fnb');
        $id = self::ID;
        $outlet = Outlet::default()->id;
        $records = [
            new Table(['outlet_id' => $outlet, 'name' => 'Meja Asing', 'qr_uuid' => self::UUID, 'status' => 'available']),
            new TableSession(['table_id' => $id, 'session_uuid' => self::UUID, 'status' => 'ordering', 'expires_at' => now()->addHour()]),
            new FnbReservation(['outlet_id' => $outlet, 'table_id' => $id, 'customer_name' => 'Asing', 'phone' => '08', 'party_size' => 2, 'reserved_at' => now()->addDay(), 'duration_minutes' => 90, 'status' => 'booked']),
            new ModifierGroup(['name' => 'Asing', 'min_select' => 0, 'max_select' => 1, 'is_required' => false]),
            (new Transaction)->forceFill(['outlet_id' => $outlet, 'invoice' => 'QR-ASING', 'cash' => 0, 'change' => 0, 'discount' => 0, 'grand_total' => 1000, 'payment_method' => 'cash', 'payment_status' => 'paid', 'origin' => 'qr', 'public_receipt_token' => self::UUID]),
            new FnbOrderQueue(['transaction_id' => $id, 'outlet_id' => $outlet, 'queue_date' => now()->toDateString(), 'queue_number' => 1, 'status' => 'queued']),
            new FnbQueueDisplay(['outlet_id' => $outlet, 'token' => self::UUID]),
        ];
        foreach ($records as $record) {
            $record->forceFill(['id' => $id])->save();
        }
        $public = ['qr/'.self::UUID, 'table-sessions/'.self::UUID.'/menu', 'orders/'.self::UUID, 'queue-display/'.self::UUID];
        foreach ($public as $path) {
            $this->getJson("/api/v1/public/{$path}")->assertOk();
        }

        app(TenantProfileAssigner::class)->assign($this->actingInTenant('fnb-api-a'), 'fnb');
        foreach ($public as $path) {
            $this->getJson("/api/v1/public/{$path}")->assertNotFound();
        }

        $permissions = ['tables-access', 'tables-update', 'reservations-access', 'reservations-update', 'modifiers-access', 'modifiers-update', 'modifiers-delete', 'kitchen-access'];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));

        foreach (['tables', 'reservations', 'modifier-groups', 'kitchen/orders'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertOk()->assertJsonCount(0, 'data');
        }
        foreach ([
            ['PUT', "tables/{$id}"], ['POST', "tables/{$id}/deactivate"], ['POST', "tables/{$id}/regenerate-qr"], ['GET', "tables/{$id}/qr"],
            ['PATCH', "reservations/{$id}/status"], ['GET', "modifier-groups/{$id}"], ['PUT', "modifier-groups/{$id}"], ['DELETE', "modifier-groups/{$id}"], ['PATCH', "kitchen/orders/{$id}/status"],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}", ['status' => 'cancelled'])->assertNotFound();
        }

        $this->actingInTenant('fnb-api-b');
        $this->assertSame('booked', FnbReservation::findOrFail($id)->status);
        $this->assertSame('queued', FnbOrderQueue::findOrFail($id)->status);
        $this->assertSame(self::UUID, Table::findOrFail($id)->qr_uuid);
        $this->assertTrue(ModifierGroup::query()->whereKey($id)->exists());
    }
}
