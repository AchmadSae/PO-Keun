<?php

namespace Tests\Feature\Docs;

use App\Domain\Core\Customer\Http\Controllers\CustomerSegmentController;
use App\Domain\Core\Outlet\Http\Controllers\OutletController;
use App\Support\ApiDocs\EndpointCatalog;
use App\Support\ApiDocs\ExampleBuilder;
use App\Support\ApiDocs\RuleExtractor;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P6-06: docs/api/endpoints/*.md and postman/*.json describe every route, are generated (not edited by
 * hand) and carry no secrets. Regenerate with `php artisan docs:api` (or `/dev sync_docs`).
 */
class ApiDocsCatalogTest extends TestCase
{
    public function test_committed_docs_and_postman_match_a_fresh_render(): void
    {
        $this->artisan('docs:api', ['--check' => true])
            ->expectsOutputToContain('sinkron')
            ->assertSuccessful();
    }

    public function test_every_route_is_in_the_postman_collection_once(): void
    {
        $collection = json_decode(file_get_contents(base_path('postman/PO-Keun.postman_collection.json')), true, flags: JSON_THROW_ON_ERROR);

        $documented = [];
        foreach ($collection['item'] as $folder) {
            foreach ($folder['item'] as $item) {
                $documented[] = $item['request']['url']['host'][0].' '.Str::before($item['name'], ' · ');
            }
        }

        $expected = [];
        foreach (Route::getRoutes() as $route) {
            if (Str::is(EndpointCatalog::EXCLUDED, $route->uri())) {
                continue;
            }
            $host = $route->getDomain() || str_starts_with($route->uri(), 'platform') ? '{{central_url}}' : '{{tenant_url}}';
            $expected[] = $host.' '.implode('|', array_diff($route->methods(), ['HEAD'])).' /'.ltrim($route->uri(), '/');
        }

        sort($documented);
        $expected = array_values(array_unique($expected)); // central routes exist once per central domain
        sort($expected);
        $this->assertSame($expected, $documented);
    }

    public function test_curated_notes_only_name_routes_that_exist(): void
    {
        $catalog = app(EndpointCatalog::class);
        $keys = array_column($catalog->endpoints(), 'key');

        $this->assertSame([], array_values(array_diff(array_keys($catalog->catalog()['endpoints']), $keys)), 'docs/api/catalog.json has notes for routes that no longer exist');
    }

    public function test_the_environment_ships_no_real_secret(): void
    {
        $environment = json_decode(file_get_contents(base_path('postman/PO-Keun.local.postman_environment.json')), true, flags: JSON_THROW_ON_ERROR);
        $values = array_column($environment['values'], 'value', 'key');

        foreach (['midtrans_server_key', 'xendit_callback_token', 'platform_password'] as $secret) {
            $this->assertSame('', $values[$secret], "{$secret} must be filled in locally, not committed");
        }
        // Only the documented demo passwords of `tenant:create --sample` (development only).
        $this->assertSame('password', $values['tenant_password']);
        $this->assertStringNotContainsString('SB-Mid-server', file_get_contents(base_path('postman/PO-Keun.postman_collection.json')));
    }

    public function test_rules_are_read_from_private_helpers_and_class_constants(): void
    {
        $rules = (new RuleExtractor)->forAction(CustomerSegmentController::class, 'store');

        $this->assertContains('in:manual,auto', $rules['rules']['type']);
        $this->assertContains('required', $rules['rules']['name']);
        $this->assertSame('redirect', $rules['response']);
    }

    public function test_rules_are_read_from_a_form_request(): void
    {
        $rules = (new RuleExtractor)->forAction(OutletController::class, 'store');

        $this->assertSame('OutletRequest', class_basename($rules['form_request']));
        $this->assertArrayHasKey('code', $rules['rules']);
    }

    public function test_examples_follow_the_rules(): void
    {
        $body = (new ExampleBuilder)->build([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:2'],
            'note' => ['nullable', 'string'],
            'kind' => ['required', 'in:standard,bundle'],
            'password' => ['required', 'confirmed'],
            'photo' => ['nullable', 'image'],
            'cover' => ['required', 'image'],
        ]);

        $this->assertSame([['product_id' => '{{product}}', 'qty' => 2]], $body['items']);
        $this->assertNull($body['note']);
        $this->assertSame('standard', $body['kind']);
        $this->assertSame($body['password'], $body['password_confirmation']);
        $this->assertSame(ExampleBuilder::FILE, $body['cover']);
        $this->assertTrue((new ExampleBuilder)->hasFile($body));
    }
}
