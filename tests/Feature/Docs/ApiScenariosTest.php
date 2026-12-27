<?php

namespace Tests\Feature\Docs;

use App\Support\ApiDocs\EndpointCatalog;
use App\Support\ApiDocs\ScenarioRenderer;
use Tests\TestCase;

/**
 * P6-13: docs/api/scenarios.json, the source of the Newman test collection, exercises every endpoint. That the
 * generated collection is up to date is checked by ApiDocsCatalogTest (docs:api --check).
 */
class ApiScenariosTest extends TestCase
{
    public function test_every_endpoint_has_a_scenario_or_a_reason_not_to(): void
    {
        $endpoints = app(EndpointCatalog::class)->endpoints();
        $keys = array_column($endpoints, 'key');
        $source = ScenarioRenderer::source();
        $covered = app(ScenarioRenderer::class)->covered($endpoints, $source);
        $excluded = array_keys($source['excluded']);

        $this->assertSame([], array_values(array_diff($keys, $covered, $excluded)), 'Add a step to docs/api/scenarios.json, or a reason under "excluded".');
        $this->assertSame([], array_values(array_diff($excluded, $keys)), 'Excluded endpoints that no longer exist.');
        $this->assertSame([], array_values(array_intersect($excluded, $covered)), 'Excluded endpoints that are covered.');
        foreach ($source['excluded'] as $key => $reason) {
            $this->assertNotSame('', trim($reason), "{$key} needs a reason");
        }
    }

    public function test_known_issues_name_their_card(): void
    {
        foreach (ScenarioRenderer::source()['groups'] as $group) {
            foreach ($group['steps'] as $step) {
                if (isset($step['known_issue'])) {
                    $this->assertMatchesRegularExpression('/^P\d+-\d+ \(#\d+\)$/', $step['known_issue'], $step['call']);
                } else {
                    $this->assertLessThan(500, $step['status'] ?? 200, "{$step['call']}: a server error is only allowed as a known issue");
                }
            }
        }
    }

    public function test_the_collection_ships_no_real_secret(): void
    {
        $variables = ScenarioRenderer::source()['variables'];

        // Set per run by scripts/ci/api-test.sh.
        foreach (['owner_password', 'platform_password', 'display_token'] as $secret) {
            $this->assertSame('', $variables[$secret], "{$secret} must not be committed");
        }
        // Values the scenarios store in the test tenant themselves.
        $this->assertStringStartsWith('api-test-', $variables['midtrans_server_key']);
        $this->assertStringStartsWith('api-test-', $variables['xendit_callback_token']);
    }
}
