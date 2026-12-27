<?php

namespace Tests\Feature\Platform;

use App\Support\ApiDocs\EndpointCatalog;
use App\Support\ApiDocs\OpenApiRenderer;
use App\Support\ApiDocs\RuleSchema;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P6-12: docs/api/openapi.json describes every route, is served at /docs/api(.json) and stays closed in
 * production. ApiDocsCatalogTest checks that it matches a fresh render. Regenerate: php artisan docs:api
 */
class ApiDocsTest extends TestCase
{
    protected ?string $tenant = null;

    public function test_committed_spec_describes_every_route(): void
    {
        $documented = [];
        foreach ($this->spec()['paths'] as $path => $item) {
            foreach (array_keys(array_diff_key($item, ['servers' => 1])) as $method) {
                $documented[] = strtoupper($method).' '.$path;
            }
        }

        $registered = [];
        foreach (Route::getRoutes() as $route) {
            if (! Str::is(EndpointCatalog::EXCLUDED, $route->uri())) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $registered[] = $method.' /'.ltrim(str_replace('?}', '}', $route->uri()), '/');
                }
            }
        }

        $registered = array_values(array_unique($registered));
        sort($documented);
        sort($registered);
        $this->assertSame($registered, $documented, 'docs/api/openapi.json is stale: run php artisan docs:api');
    }

    public function test_every_operation_is_well_formed(): void
    {
        $spec = $this->spec();
        $tags = array_column($spec['tags'], 'name');
        $ids = [];

        foreach ($spec['paths'] as $path => $item) {
            $this->assertNotEmpty($item['servers'], $path);
            foreach (array_diff_key($item, ['servers' => 1]) as $method => $operation) {
                $ids[] = $operation['operationId'];
                $this->assertSame([], array_diff($operation['tags'], $tags), "{$method} {$path}");
                $this->assertNotEmpty($operation['responses'], "{$method} {$path}");

                preg_match_all('/\{(\w+)\}/', $path, $m);
                $declared = array_column(array_filter($operation['parameters'] ?? [], fn ($p) => ($p['in'] ?? null) === 'path'), 'name');
                $this->assertEqualsCanonicalizing($m[1], $declared, "{$method} {$path}");
            }
        }
        $this->assertSame($ids, array_values(array_unique($ids)), 'operationId must be unique');

        preg_match_all('~"\$ref":"#/([^"]+)"~', json_encode($spec, JSON_UNESCAPED_SLASHES), $refs);
        $this->assertNotEmpty($refs[1]);
        foreach (array_unique($refs[1]) as $ref) {
            $this->assertNotNull(data_get($spec, str_replace('/', '.', $ref)), "unresolved \$ref {$ref}");
        }
    }

    public function test_api_operations_keep_their_inferred_schemas(): void
    {
        $spec = $this->spec();

        $checkout = $spec['paths']['/api/qr/{session}/checkout']['post'];
        $this->assertArrayHasKey('410', $checkout['responses']);
        $this->assertSame(['items', 'payment_method'], $checkout['requestBody']['content']['application/json']['schema']['required']);
        $this->assertStringContainsString('{tenant}', $spec['paths']['/api/webhooks/midtrans']['servers'][0]['url']);
        $this->assertStringNotContainsString('server_key', json_encode($spec['paths']['/api/webhooks/midtrans']['post']['parameters'] ?? []));
    }

    public function test_docs_are_served_without_touching_the_app_session(): void
    {
        $this->actingOnCentral();

        $this->get('/docs/api')->assertOk()->assertSee('/docs/api.json')->assertCookieMissing(config('session.cookie'));

        $json = $this->get('/docs/api.json')->assertOk()->assertHeader('Content-Type', 'application/json');
        $this->assertSame(base_path(OpenApiRenderer::FILE), $json->baseResponse->getFile()->getPathname());
    }

    public function test_docs_are_closed_in_production_unless_opted_in(): void
    {
        $this->actingOnCentral();
        $this->app['env'] = 'production';

        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/api.json')->assertForbidden();

        config(['app.api_docs_public' => true]);
        $this->get('/docs/api.json')->assertOk();
    }

    public function test_validation_rules_become_json_schema(): void
    {
        $schema = json_decode(json_encode((new RuleSchema)->build([
            'name' => ['required', 'string', 'max:50'],
            'kind' => ['nullable', 'in:a,b'],
            'level' => ['required', 'integer', 'in:1,2'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'between:1,9'],
            'password' => ['required', 'confirmed'],
            'both' => ['required', 'nullable'],
        ])), true);

        $p = $schema['properties'];
        $this->assertSame(['name', 'level', 'items', 'password', 'password_confirmation'], $schema['required']);
        $this->assertSame(['type' => 'string', 'maxLength' => 50], $p['name']);
        $this->assertSame(['type' => ['string', 'null'], 'enum' => ['a', 'b', null]], $p['kind']);
        $this->assertSame([1, 2], $p['level']['enum']);
        $this->assertSame('binary', $p['photo']['format']);
        $this->assertArrayNotHasKey('maxLength', $p['photo']);
        $this->assertSame(1, $p['items']['minItems']);
        $this->assertSame('integer', $p['items']['items']['properties']['product_id']['type']);
        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'maximum' => 9], $p['items']['items']['properties']['qty']);
    }

    private function spec(): array
    {
        return json_decode(file_get_contents(base_path(OpenApiRenderer::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }
}
