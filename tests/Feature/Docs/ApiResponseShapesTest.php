<?php

namespace Tests\Feature\Docs;

use App\Support\ApiDocs\OpenApiRenderer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * P7-06.9: the frontend generates its client from docs/api/openapi.json, so every /api/v1 endpoint documents what
 * it answers. That the document is up to date is checked by ApiDocsCatalogTest; that it matches what the server
 * really sends by tests/api/check-responses.mjs, after the Newman run.
 */
class ApiResponseShapesTest extends TestCase
{
    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spec = json_decode(File::get(base_path(OpenApiRenderer::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_v1_endpoint_documents_its_success_response(): void
    {
        $problems = [];
        foreach ($this->operations() as $name => $operation) {
            $success = array_filter($operation['responses'], fn ($status) => Str::startsWith((string) $status, '2'), ARRAY_FILTER_USE_KEY);
            if ($success === []) {
                $problems[] = "{$name}: no 2xx response";
            }
            foreach ($success as $status => $response) {
                if ((int) $status === 204) {
                    continue;
                }
                if (empty($response['content'])) {
                    $problems[] = "{$name} {$status}: no content";
                }
                foreach ($response['content'] ?? [] as $type => $media) {
                    if ($type !== 'application/json') {
                        continue;
                    }
                    if (($this->resolve($media['schema'])['type'] ?? null) !== 'object') {
                        $problems[] = "{$name} {$status}: not a JSON object";
                    }
                    array_push($problems, ...$this->untyped($media['schema'], "{$name} {$status}"));
                }
            }
        }

        $this->assertSame([], $problems, 'Scramble cannot infer these: add a type with /** @var … */ above the array key, @scramble-return on the service method, or @response on the action. Then run php artisan docs:api.');
    }

    public function test_every_v1_endpoint_documents_the_error_format(): void
    {
        $problems = [];
        foreach ($this->operations() as $name => $operation) {
            if (! isset($operation['responses']['default'])) {
                $problems[] = "{$name}: no default error";
            }
            foreach ($operation['responses'] as $status => $response) {
                if ((int) $status >= 400 && ! Str::startsWith($response['$ref'] ?? '', '#/components/responses/Api')) {
                    $problems[] = "{$name} {$status}: not the error format of ADR-0008";
                }
            }
        }

        $this->assertSame([], $problems);
        $this->assertSame(['message', 'code'], $this->spec['components']['schemas']['ApiError']['required']);
    }

    public function test_every_error_code_in_the_code_is_documented(): void
    {
        $problems = [];
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/new ApiException\((?:Response::)?(\w+), '(\w+)'/", $file->getContents(), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $status, $code]) {
                $status = (int) (is_numeric($status) ? $status : constant(Response::class.'::'.$status));
                if (! in_array($code, OpenApiRenderer::API_ERRORS[$status][1] ?? [], true)) {
                    $problems[] = "{$file->getRelativePathname()}: {$status} {$code}";
                }
            }
        }

        $this->assertSame([], $problems, 'Add the code to OpenApiRenderer::API_ERRORS.');
    }

    public function test_endpoints_named_in_the_screen_list_exist(): void
    {
        preg_match_all('/`(GET|POST|PUT|PATCH|DELETE) (\/api\/v1\/[^`]+)`/', File::get(base_path('docs/ui/screens.md')), $matches, PREG_SET_ORDER);
        $this->assertNotEmpty($matches);

        $operations = array_keys(iterator_to_array($this->operations()));
        $missing = array_diff(array_map(fn ($match) => "{$match[1]} {$match[2]}", $matches), $operations);

        $this->assertSame([], array_values($missing));
    }

    /** @return iterable<string, array> "GET /api/v1/me" => operation */
    private function operations(): iterable
    {
        foreach ($this->spec['paths'] as $path => $item) {
            if (Str::startsWith($path, '/api/v1/')) {
                foreach (array_intersect_key($item, array_flip(['get', 'post', 'put', 'patch', 'delete'])) as $verb => $operation) {
                    yield Str::upper($verb).' '.$path => $operation;
                }
            }
        }
    }

    private function resolve(array $schema): array
    {
        return isset($schema['$ref']) ? $this->spec['components']['schemas'][Str::afterLast($schema['$ref'], '/')] : $schema;
    }

    /** @return list<string> places where the schema says nothing; a free-form map must say so with additionalProperties */
    private function untyped(array $schema, string $at, array $seen = []): array
    {
        if (isset($schema['$ref'])) {
            return in_array($schema['$ref'], $seen, true) ? [] : $this->untyped($this->resolve($schema), $at, [...$seen, $schema['$ref']]);
        }

        $problems = [];
        foreach (['anyOf', 'oneOf', 'allOf'] as $combination) {
            if (isset($schema[$combination])) {
                foreach ($schema[$combination] as $option) {
                    if ($combination === 'allOf' && array_keys($option) === ['type', 'required']) {
                        continue; // Only says which fields of the other part are always there.
                    }
                    array_push($problems, ...$this->untyped($option, $at, $seen));
                }

                return $problems;
            }
        }

        $types = (array) ($schema['type'] ?? []);
        if ($types === [] && ! isset($schema['enum']) && ! array_key_exists('const', $schema)) {
            return ["{$at}: no type"];
        }
        if (in_array('array', $types, true)) {
            $problems = empty($schema['items']) ? ["{$at}: array of anything"] : $this->untyped($schema['items'], $at.'[]', $seen);
        }
        if (in_array('object', $types, true)) {
            if (empty($schema['properties']) && ! isset($schema['additionalProperties'])) {
                $problems[] = "{$at}: object without fields";
            }
            foreach ($schema['properties'] ?? [] as $name => $property) {
                array_push($problems, ...$this->untyped($property, "{$at}.{$name}", $seen));
            }
        }

        return $problems;
    }
}
