<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use App\Models\User;
use App\Support\ApiDocs\OpenApiRenderer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** P7-06.10 (#189): what /me, login and the outlet switch really answer is what docs/api/openapi.json says. */
class MeContractApiTest extends TestCase
{
    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spec = json_decode(File::get(base_path(OpenApiRenderer::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_me_of_an_owner_with_a_shift_and_an_open_invoice(): void
    {
        $owner = User::factory()->create()->assignRole(Role::findOrCreate('super-admin', 'web'));
        CashierShift::create([
            'user_id' => $owner->id, 'opened_by' => $owner->id, 'outlet_id' => Outlet::default()->id,
            'opening_cash' => 50000, 'opened_at' => now(), 'status' => 'open',
        ]);
        $this->pastDueWithInvoice();

        $data = $this->me($owner);

        $this->assertNotNull($data['active_shift']);
        $this->assertSame('past_due', $data['subscription']['status']);
        $this->assertSame(['number', 'amount', 'due_at'], array_keys($data['subscription']['invoice']));
        $this->assertNotEmpty($data['outlets']);
    }

    public function test_me_of_staff_without_shift_does_not_show_the_invoice(): void
    {
        $this->pastDueWithInvoice();
        $user = User::factory()->create()->givePermissionTo(Permission::findOrCreate('transactions-access', 'web'));

        $data = $this->me($user);

        $this->assertSame(['transactions-access'], $data['permissions']);
        $this->assertNull($data['active_shift']);
        $this->assertNull($data['subscription']['invoice']);
    }

    public function test_me_without_an_outlet_and_without_a_subscription(): void
    {
        Subscription::where('tenant_id', 'test-a')->delete();
        Outlet::query()->update(['active' => false, 'is_default' => false]);

        $data = $this->me(User::factory()->create());

        $this->assertNull($data['current_outlet']);
        $this->assertSame([], $data['outlets']);
        $this->assertSame(['none', false], [$data['subscription']['status'], $data['subscription']['grants']]);
    }

    public function test_login_and_the_outlet_switch(): void
    {
        config(['security.bot_guard.enabled' => false]);
        $user = User::factory()->create();

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->assertOk();
        $this->assertDocumented('/api/v1/auth/login', 'post', $login->json());

        $switch = $this->postJson('/api/v1/outlets/switch', ['outlet_id' => Outlet::default()->id])->assertOk();
        $this->assertDocumented('/api/v1/outlets/switch', 'post', $switch->json());
    }

    public function test_every_login_field_is_documented(): void
    {
        $body = $this->spec['paths']['/api/v1/auth/login']['post']['requestBody'];
        $fields = [];
        $required = [];
        foreach ($body['content']['application/json']['schema']['allOf'] as $part) {
            $part = $this->resolve($part);
            $fields += $part['properties'];
            $required = [...$required, ...$part['required'] ?? []];
        }

        $this->assertTrue($body['required'] ?? false);
        $this->assertEqualsCanonicalizing(
            ['email', 'password', 'remember', config('security.bot_guard.token_field'), config('security.bot_guard.honeypot_field')],
            array_keys($fields)
        );
        $this->assertSame(['email', 'password'], $required);
        $this->assertSame('boolean', $fields['remember']['type']);
    }

    private function me(User $user): array
    {
        $json = $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->json();
        $this->assertDocumented('/api/v1/me', 'get', $json);

        return $json['data'];
    }

    private function pastDueWithInvoice(): void
    {
        $subscription = Subscription::where('tenant_id', 'test-a')->sole();
        $subscription->update(['status' => 'past_due']);
        $subscription->invoices()->create([
            'tenant_id' => 'test-a', 'number' => 'INV-UJI-1', 'amount' => 149000, 'currency' => 'IDR',
            'status' => SubscriptionInvoice::STATUS_OPEN, 'due_at' => now()->subDay(), 'plan_snapshot' => [],
        ]);
    }

    private function assertDocumented(string $path, string $method, array $json): void
    {
        $schema = $this->spec['paths'][$path][$method]['responses']['200']['content']['application/json']['schema'];

        $this->assertSame([], $this->differences($schema, $json, '$'));
    }

    private function resolve(array $schema): array
    {
        return isset($schema['$ref']) ? $this->spec['components']['schemas'][Str::afterLast($schema['$ref'], '/')] : $schema;
    }

    /** @return list<string> where the value differs from the schema; a field the schema does not name is a difference too */
    private function differences(array $schema, mixed $value, string $at): array
    {
        $schema = $this->resolve($schema);
        $types = (array) $schema['type'];
        $type = match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            $value === [] => in_array('array', $types, true) ? 'array' : 'object',
            default => array_is_list($value) ? 'array' : 'object',
        };
        if (! in_array($type, $types, true)) {
            return ["{$at}: {$type}, not ".implode('|', $types)];
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return ["{$at}: {$value} is not in the enum"];
        }

        $problems = [];
        if ($type === 'array') {
            foreach ($value as $item) {
                array_push($problems, ...$this->differences($schema['items'], $item, $at.'[]'));
            }
        }
        if ($type === 'object') {
            foreach (array_diff($schema['required'] ?? [], array_keys($value)) as $name) {
                $problems[] = "{$at}.{$name}: missing";
            }
            foreach ($value as $name => $item) {
                array_push($problems, ...(isset($schema['properties'][$name])
                    ? $this->differences($schema['properties'][$name], $item, "{$at}.{$name}")
                    : ["{$at}.{$name}: not documented"]));
            }
        }

        return $problems;
    }
}
