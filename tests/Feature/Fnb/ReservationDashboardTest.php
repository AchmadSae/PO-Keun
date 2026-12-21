<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\Table;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P4-06 (#39): table reservations in the dashboard, behind capability:fnb.reservation.manage
 * and the reservations-* permissions. Two active (booked|seated) reservations on the same
 * table must not overlap in time; a cancelled one no longer blocks its slot. Outlet isolation
 * mirrors KitchenDashboardTest; cross-tenant isolation is structural here (one database per
 * tenant, ADR-0002, already covered by tests/Feature/Tenancy) rather than a feature of this
 * code, so it is not re-tested per feature.
 */
class ReservationDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'reservations-access', 'reservations-create', 'reservations-update'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_an_overlapping_reservation_on_the_same_table_is_rejected(): void
    {
        $table = $this->tableAt(Outlet::default());
        $user = $this->userWith(['reservations-access', 'reservations-create']);

        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Budi',
            'phone' => '08123456789',
            'party_size' => 2,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->format('Y-m-d H:i'),
        ])->assertRedirect(route('reservations.index'));

        // 30 minutes into the first reservation's 90-minute window: overlaps.
        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Siti',
            'phone' => '08199999999',
            'party_size' => 4,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->addMinutes(30)->format('Y-m-d H:i'),
        ])->assertSessionHasErrors('reserved_at');

        $this->assertSame(1, FnbReservation::count());
    }

    public function test_a_reservation_right_after_the_first_one_ends_is_accepted(): void
    {
        $table = $this->tableAt(Outlet::default());
        $user = $this->userWith(['reservations-access', 'reservations-create']);

        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Budi',
            'phone' => '08123456789',
            'party_size' => 2,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->format('Y-m-d H:i'),
        ])->assertRedirect();

        // Exactly 90 minutes later, at the default duration's boundary: no overlap.
        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Siti',
            'phone' => '08199999999',
            'party_size' => 4,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->addMinutes(90)->format('Y-m-d H:i'),
        ])->assertRedirect();

        $this->assertSame(2, FnbReservation::count());
    }

    public function test_a_cancelled_reservation_no_longer_blocks_its_slot(): void
    {
        $table = $this->tableAt(Outlet::default());
        $user = $this->userWith(['reservations-access', 'reservations-create', 'reservations-update']);

        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Budi',
            'phone' => '08123456789',
            'party_size' => 2,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->format('Y-m-d H:i'),
        ])->assertRedirect();
        $reservation = FnbReservation::sole();

        $this->actingAs($user)->patch(route('reservations.status.update', $reservation), ['status' => 'cancelled'])->assertRedirect();

        // Same table, overlapping time, but the only existing reservation there is cancelled.
        $this->actingAs($user)->post(route('reservations.store'), [
            'table_id' => $table->id,
            'customer_name' => 'Siti',
            'phone' => '08199999999',
            'party_size' => 4,
            'reserved_at' => now(tenant('timezone'))->addHours(2)->addMinutes(10)->format('Y-m-d H:i'),
        ])->assertRedirect();

        $this->assertSame(2, FnbReservation::count());
    }

    public function test_only_the_valid_next_statuses_are_accepted(): void
    {
        $reservation = $this->reservationAt(Outlet::default());
        $user = $this->userWith(['reservations-access', 'reservations-update']);

        $this->actingAs($user)->patch(route('reservations.status.update', $reservation), ['status' => 'seated'])->assertRedirect();
        $this->assertSame('seated', $reservation->fresh()->status);

        // seated is terminal: it cannot be cancelled afterwards.
        $this->actingAs($user)->patch(route('reservations.status.update', $reservation), ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');
        $this->assertSame('seated', $reservation->fresh()->status);
    }

    public function test_a_user_of_another_outlet_cannot_update_a_reservation_of_a_different_outlet(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $reservation = $this->reservationAt($branch);

        $user = $this->userWith(['reservations-access', 'reservations-update']);
        Outlet::default()->users()->attach($user->id);

        $this->actingAs($user)->patch(route('reservations.status.update', $reservation), ['status' => 'seated'])
            ->assertNotFound();
        $this->assertSame('booked', $reservation->fresh()->status);
    }

    public function test_the_reservation_screen_requires_the_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('dashboard-access');

        $this->actingAs($user)->get(route('reservations.index'))->assertForbidden();
    }

    public function test_the_reservation_screen_requires_the_capability_a_retail_profile_does_not_have(): void
    {
        $user = $this->userWith(['reservations-access']);

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store', ['fnb', 'retail_store']);

        $this->actingAs($user)->get(route('reservations.index'))->assertForbidden();
    }

    private function reservationAt(Outlet $outlet): FnbReservation
    {
        return FnbReservation::create([
            'outlet_id' => $outlet->id,
            'table_id' => $this->tableAt($outlet)->id,
            'customer_name' => 'Budi',
            'phone' => '08123456789',
            'party_size' => 2,
            'reserved_at' => now()->addHours(2),
            'duration_minutes' => 90,
            'status' => 'booked',
        ]);
    }

    private function tableAt(Outlet $outlet): Table
    {
        return Table::create([
            'outlet_id' => $outlet->id,
            'name' => 'Meja '.Str::random(6), 'slug' => 'meja-'.Str::lower(Str::random(8)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }
}
