<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Fnb\Services\TableManagementService;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Database\Seeders\Tenant\FnbTableSampleSeeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P6-11 (#112): dashboard endpoints to manage F&B tables and their QR codes, which did not
 * exist (tables could only be made with tinker).
 *
 * Switches tenants and uses dedicated tenants without a wrapping transaction (same
 * reasoning as QueueDisplayCrossTenantTest); each test starts with no tables.
 */
class TableManagementTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private const PERMISSIONS = ['tables-access', 'tables-create', 'tables-update'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBareTenant('tables-retail', 'retail_store');
        $this->createBareTenant('tables-b');
        $this->createBareTenant('tables-a');

        foreach (['tables-retail', 'tables-b', 'tables-a'] as $slug) {
            $this->actingInTenant($slug);
            TableSession::query()->delete();
            Table::withoutOutletScope()->delete();
        }
    }

    public function test_an_admin_creates_lists_and_updates_tables_of_the_current_outlet(): void
    {
        $admin = $this->admin();

        $created = $this->actingAs($admin)->postJson(route('tables.store'), [
            'name' => 'Meja 1',
            'capacity' => 4,
            'location' => 'Teras',
        ])->assertCreated()->json('table');

        $this->assertSame(Outlet::default()->id, $created['outlet_id']);
        $this->assertTrue($created['is_active']);
        $this->assertTrue(Str::isUuid($created['qr_uuid']));
        $this->assertSame(route('fnb.qr.page', $created['qr_uuid']), $created['order_url']);

        $this->actingAs($admin)->putJson(route('tables.update', $created['id']), [
            'name' => 'Meja VIP',
            'capacity' => 8,
        ])->assertOk()->assertJsonPath('table.name', 'Meja VIP')->assertJsonPath('table.location', null);

        $this->actingAs($admin)->getJson(route('tables.index'))
            ->assertOk()
            ->assertJsonCount(1, 'tables')
            ->assertJsonPath('tables.0.name', 'Meja VIP')
            ->assertJsonPath('tables.0.capacity', 8);

        $this->assertTrue(AuditLog::where('event', 'table.created')->where('auditable_id', $created['id'])->exists());
        $this->assertTrue(AuditLog::where('event', 'table.updated')->where('auditable_id', $created['id'])->exists());
    }

    public function test_invalid_input_and_a_duplicate_name_in_the_same_outlet_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson(route('tables.store'), ['name' => 'Meja 1'])->assertCreated();

        $this->actingAs($admin)->postJson(route('tables.store'), ['name' => 'Meja 1'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('tables.store'), ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('tables.store'), ['name' => 'Meja 2', 'capacity' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('capacity');

        $this->assertSame(1, Table::count());

        // The same name is fine at another outlet.
        $other = Outlet::create(['code' => 'CAB-'.Str::upper(Str::random(4)), 'name' => 'Cabang']);
        Table::withoutOutletScope()->create(['outlet_id' => $other->id, 'name' => 'Meja 2', 'qr_uuid' => (string) Str::uuid()]);
        $this->actingAs($admin)->postJson(route('tables.store'), ['name' => 'Meja 2'])->assertCreated();
    }

    public function test_a_deactivated_table_no_longer_opens_a_session_and_can_be_activated_again(): void
    {
        $admin = $this->admin();
        $table = $this->table('Meja 3');

        $this->actingAs($admin)->postJson(route('tables.deactivate', $table))
            ->assertOk()->assertJsonPath('table.is_active', false);
        $this->getJson(route('api.qr.open', $table->qr_uuid))->assertNotFound();
        $this->assertSame(0, TableSession::where('table_id', $table->id)->count());

        $this->actingAs($admin)->postJson(route('tables.activate', $table))
            ->assertOk()->assertJsonPath('table.is_active', true);
        $this->getJson(route('api.qr.open', $table->qr_uuid))->assertOk();
    }

    public function test_a_table_with_an_open_session_cannot_be_deactivated(): void
    {
        $admin = $this->admin();
        $table = $this->table('Meja 4');
        $this->getJson(route('api.qr.open', $table->qr_uuid))->assertOk();

        $this->actingAs($admin)->postJson(route('tables.deactivate', $table))
            ->assertUnprocessable()->assertJsonValidationErrors('table');
        $this->assertTrue($table->fresh()->isActive());

        // Once the session is closed it can.
        TableSession::where('table_id', $table->id)->update(['status' => 'closed']);
        $this->actingAs($admin)->postJson(route('tables.deactivate', $table))->assertOk();
    }

    public function test_regenerating_the_qr_retires_the_old_code(): void
    {
        $admin = $this->admin();
        $table = $this->table('Meja 5');
        $old = $table->qr_uuid;

        $new = $this->actingAs($admin)->postJson(route('tables.regenerate-qr', $table))->assertOk()->json('table.qr_uuid');

        $this->assertNotSame($old, $new);
        $this->getJson(route('api.qr.open', $old))->assertNotFound();
        $this->getJson(route('api.qr.open', $new))->assertOk();
        $this->assertTrue(AuditLog::where('event', 'table.qr_regenerated')->where('auditable_id', $table->id)->exists());
    }

    public function test_the_qr_image_encodes_the_order_url(): void
    {
        $admin = $this->admin();
        $table = $this->table('Meja 6');
        $url = route('fnb.qr.page', $table->qr_uuid);

        $svg = $this->actingAs($admin)->get(route('tables.qr', ['table' => $table, 'size' => 300]));
        $svg->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $expected = (new Writer(new ImageRenderer(new RendererStyle(300), new SvgImageBackEnd)))->writeString($url);
        $this->assertSame($expected, $svg->getContent());
        $this->assertSame($expected, app(TableManagementService::class)->qrImage($table, 'svg', 300));

        $png = $this->actingAs($admin)->get(route('tables.qr', ['table' => $table, 'format' => 'png']));
        $png->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());

        $this->actingAs($admin)->getJson(route('tables.qr', ['table' => $table, 'format' => 'gif']))
            ->assertUnprocessable()->assertJsonValidationErrors('format');
    }

    public function test_a_table_of_another_outlet_is_not_found(): void
    {
        $admin = $this->admin();
        $other = Outlet::create(['code' => 'CAB-'.Str::upper(Str::random(4)), 'name' => 'Cabang Lain']);
        $foreign = Table::withoutOutletScope()->create(['outlet_id' => $other->id, 'name' => 'Meja Cabang', 'qr_uuid' => (string) Str::uuid()]);

        $this->actingAs($admin)->putJson(route('tables.update', $foreign->id), ['name' => 'X'])->assertNotFound();
        $this->actingAs($admin)->postJson(route('tables.deactivate', $foreign->id))->assertNotFound();
        $this->actingAs($admin)->get(route('tables.qr', $foreign->id))->assertNotFound();
        $this->actingAs($admin)->getJson(route('tables.index'))->assertOk()->assertJsonCount(0, 'tables');
    }

    public function test_permissions_are_required(): void
    {
        $table = $this->table('Meja 7');
        $viewer = $this->userWith(['tables-access']);

        $this->actingAs($viewer)->getJson(route('tables.index'))->assertOk();
        $this->actingAs($viewer)->postJson(route('tables.store'), ['name' => 'Meja 8'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('tables.deactivate', $table))->assertForbidden();
        $this->actingAs($this->userWith([]))->getJson(route('tables.index'))->assertForbidden();
    }

    public function test_a_tenant_without_the_fnb_profile_is_denied(): void
    {
        $this->actingInTenant('tables-retail');

        $this->actingAs($this->admin())->getJson(route('tables.index'))->assertForbidden();
    }

    public function test_tables_stay_inside_their_own_tenant(): void
    {
        $this->actingInTenant('tables-b');
        $foreign = $this->table('Meja Tenant B');

        $this->actingInTenant('tables-a');
        $this->actingAs($this->admin())->getJson(route('tables.index'))
            ->assertOk()
            ->assertJsonMissing(['qr_uuid' => $foreign->qr_uuid]);
        $this->getJson(route('api.qr.open', $foreign->qr_uuid))->assertNotFound();
    }

    public function test_the_sample_seeder_creates_tables_once(): void
    {
        $this->seed(FnbTableSampleSeeder::class);
        $this->seed(FnbTableSampleSeeder::class);

        $this->assertSame(4, Table::count());
        $this->assertSame(Outlet::default()->id, Table::first()->outlet_id);
    }

    private function table(string $name): Table
    {
        return app(TableManagementService::class)->create(['name' => $name, 'capacity' => 4]);
    }

    private function admin(): User
    {
        return $this->userWith(self::PERMISSIONS);
    }

    /** @param list<string> $permissions */
    private function userWith(array $permissions): User
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }
}
