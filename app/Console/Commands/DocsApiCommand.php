<?php

namespace App\Console\Commands;

use App\Support\ApiDocs\EndpointCatalog;
use App\Support\ApiDocs\MarkdownRenderer;
use App\Support\ApiDocs\OpenApiRenderer;
use App\Support\ApiDocs\PostmanRenderer;
use App\Support\ApiDocs\ScenarioRenderer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes docs/api/endpoints/*.md, docs/api/openapi.json and the Postman collection from the routes, their
 * middleware and validation rules, and docs/api/catalog.json, plus the test collection from
 * docs/api/scenarios.json. --check only compares and fails when a file is stale.
 */
class DocsApiCommand extends Command
{
    protected $signature = 'docs:api {--check : Fail when the committed files differ from a fresh render, write nothing}';

    protected $description = 'Generate the endpoint documentation, the OpenAPI document and the Postman collections';

    public function handle(EndpointCatalog $catalog, MarkdownRenderer $markdown, PostmanRenderer $postman, OpenApiRenderer $openApi, ScenarioRenderer $scenarios): int
    {
        $features = $catalog->features();
        $files = [];
        foreach ($markdown->render($features, $catalog->catalog()) as $name => $contents) {
            $files['docs/api/endpoints/'.$name] = $contents;
        }
        $files[OpenApiRenderer::FILE] = $this->json($openApi->render($features, $catalog->catalog()));
        $files['postman/PO-Keun.postman_collection.json'] = $this->json($postman->collection($features, $catalog->catalog()));
        $files['postman/PO-Keun.local.postman_environment.json'] = $this->json($postman->environment($features, $catalog->catalog()));
        $files[ScenarioRenderer::FILE] = $this->json($scenarios->render(array_merge(...array_column($features, 'endpoints')), ScenarioRenderer::source()));

        $stale = [];
        foreach ($files as $path => $contents) {
            $absolute = base_path($path);
            if (! is_file($absolute) || file_get_contents($absolute) !== $contents) {
                $stale[] = $path;
            }
        }
        // Pages of features that no longer exist.
        foreach (File::glob(base_path('docs/api/endpoints/*.md')) as $existing) {
            $relative = 'docs/api/endpoints/'.basename($existing);
            if (! isset($files[$relative])) {
                $stale[] = $relative.' (tidak dipakai lagi)';
            }
        }

        $count = array_sum(array_map(fn ($f) => count($f['endpoints']), $features));

        if ($this->option('check')) {
            if ($stale !== []) {
                $this->error('Dokumentasi API basi. Jalankan: php artisan docs:api');
                foreach ($stale as $path) {
                    $this->line(" - {$path}");
                }

                return self::FAILURE;
            }
            $this->info("Dokumentasi API sinkron ({$count} endpoint).");

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(base_path('docs/api/endpoints'));
        File::ensureDirectoryExists(base_path('postman'));
        foreach (File::glob(base_path('docs/api/endpoints/*.md')) as $existing) {
            if (! isset($files['docs/api/endpoints/'.basename($existing)])) {
                File::delete($existing);
            }
        }
        foreach ($files as $path => $contents) {
            File::put(base_path($path), $contents);
        }

        $this->info(sprintf('%d endpoint, %d fitur. %d file diperbarui.', $count, count($features), count($stale)));

        return self::SUCCESS;
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }
}
