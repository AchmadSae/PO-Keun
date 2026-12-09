<?php

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The OpenAPI spec (docs/api/openapi.json) must describe exactly the routes under /api, so docs cannot drift.
 * Regenerate with: php artisan scramble:export --path=docs/api/openapi.json
 */
class ApiDocsTest extends TestCase
{
    public function test_committed_spec_matches_registered_api_routes(): void
    {
        $spec = json_decode(file_get_contents(base_path('docs/api/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' /api'.$path;
            }
        }

        $registered = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $registered[] = $method.' /'.$route->uri();
                }
            }
        }

        sort($documented);
        sort($registered);
        $this->assertSame($registered, $documented, 'docs/api/openapi.json is stale: run php artisan scramble:export --path=docs/api/openapi.json');
    }

    public function test_spec_exposes_no_secrets_and_tenant_server_template(): void
    {
        $spec = json_decode(file_get_contents(base_path('docs/api/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('{tenant}', $spec['servers'][0]['url']);
        $this->assertStringNotContainsString('server_key', json_encode($spec['paths']['/webhooks/midtrans']['post']['parameters'] ?? []));
    }
}
