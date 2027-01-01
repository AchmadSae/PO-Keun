<?php

namespace App\Support\ApiDocs;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * One OpenAPI 3.1 document with every endpoint (P6-12), from the same EndpointCatalog as the Markdown pages
 * and the Postman collection: one tag per feature. Operations under /api keep the request and response
 * schemas inferred by Scramble (ApiDocsServiceProvider); all others are described from middleware and
 * validation rules, with the generic responses of the Laravel/Inertia surface.
 */
class OpenApiRenderer
{
    public const FILE = 'docs/api/openapi.json';

    /** Responses of an Inertia page, by name in components. */
    private const PAGE = 'InertiaPage';

    public function __construct(
        private readonly RuleSchema $schemas,
        private readonly Generator $scramble,
    ) {}

    public function render(array $features, array $catalog): array
    {
        $scramble = $this->scrambleSpec();
        $paths = [];
        $ids = [];

        foreach ($features as $feature) {
            foreach ($feature['endpoints'] as $endpoint) {
                $path = preg_replace('/\{(\w+)\?\}/', '{$1}', $endpoint['path']);
                $server = $endpoint['surface'] === 'central' ? 'central' : 'tenant';

                foreach ($endpoint['methods'] as $method) {
                    $verb = strtolower($method);
                    $inferred = $endpoint['api'] ? ($scramble['paths'][Str::after($path, '/api')][$verb] ?? null) : null;
                    $operation = $this->operation($endpoint, $feature, $inferred);
                    $operation['operationId'] = $this->operationId($endpoint, $verb, $ids);

                    if (isset($paths[$path][$verb])) {
                        // Only "GET /": the same path on the tenant host and on the central host.
                        $paths[$path][$verb]['summary'] .= ' / '.$operation['summary'];
                        $paths[$path][$verb]['description'] .= "\n\n**Di host lain ({$feature['title']}):** ".$operation['description'];
                        $paths[$path][$verb]['tags'][] = $feature['title'];
                        $paths[$path]['servers'] = array_merge($this->servers('tenant'), $this->servers('central'));

                        continue;
                    }

                    $paths[$path][$verb] = $operation;
                    $paths[$path]['servers'] ??= $this->servers($server);
                }
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $catalog['openapi']['title'] ?? 'API',
                'version' => (string) config('scramble.info.version', '0.0.1'),
                'description' => $catalog['openapi']['description'] ?? '',
            ],
            'servers' => $this->servers('tenant'),
            'tags' => array_map(fn ($f) => ['name' => $f['title'], 'description' => ($f['description'] ?? '').' Modul: '.($f['module'] ?? '-').'.'], $features),
            'paths' => $paths,
            'components' => $this->components($scramble['components'] ?? []),
        ];
    }

    private function operation(array $e, array $feature, ?array $inferred): array
    {
        $operation = [
            'tags' => [$feature['title']],
            'summary' => $e['summary'],
            'description' => $this->description($e, $inferred['description'] ?? null),
        ];

        $parameters = $inferred['parameters'] ?? $this->parameters($e);
        if ($parameters) {
            $operation['parameters'] = $parameters;
        }

        $body = $inferred['requestBody'] ?? $this->requestBody($e);
        if ($body) {
            $operation['requestBody'] = $body;
        }

        $operation['responses'] = $inferred['responses'] ?? $this->responses($e);
        ksort($operation['responses']);
        $operation['security'] = $this->security($e);

        if ($e['permissions']) {
            $operation['x-permissions'] = $e['permissions'];
        }
        if ($e['capabilities']) {
            $operation['x-capabilities'] = $e['capabilities'];
        }

        return $operation;
    }

    private function description(array $e, ?string $inferred): string
    {
        $lines = [];
        if ($inferred) {
            $lines[] = $inferred;
        }
        if ($e['notes']) {
            $lines[] = $e['notes'];
        }

        $access = ['**Akses:** '.match ($e['auth']) {
            'session' => 'login tenant (sesi)',
            'platform' => 'login operator platform (sesi)',
            'guest' => 'hanya saat belum login',
            'webhook' => 'tanda tangan atau token provider',
            default => 'publik',
        }];
        foreach (['permissions' => 'Permission', 'capabilities' => 'Capability', 'flags' => 'Syarat'] as $key => $label) {
            if ($e[$key]) {
                $access[] = "**{$label}:** ".implode(', ', array_map(fn ($v) => "`{$v}`", $e[$key]));
            }
        }
        $access[] = '**Route:** '.($e['name'] ? "`{$e['name']}`" : '(tanpa nama)')." · `{$e['action']}`";
        $lines[] = implode("  \n", $access);

        return implode("\n\n", $lines);
    }

    private function parameters(array $e): array
    {
        $parameters = [];
        foreach ($e['params'] as $param) {
            // OpenAPI has no optional path parameters: the route also answers without this segment.
            $parameters[] = array_filter([
                'name' => $param['name'],
                'in' => 'path',
                'required' => true,
                'description' => $param['optional'] ? 'Opsional di route: segmen ini boleh dihilangkan.' : null,
                'schema' => ['type' => 'string'],
            ], fn ($v) => $v !== null);
        }

        if ($e['method'] === 'GET') {
            $schema = $this->schemas->build($e['rules']);
            $properties = (array) $schema['properties'];
            foreach ($e['query'] as $name => $value) {
                $properties[$name] ??= ['type' => 'string'];
            }
            foreach ($properties as $name => $property) {
                $parameters[] = [
                    'name' => (string) $name,
                    'in' => 'query',
                    'required' => in_array($name, $schema['required'] ?? [], true),
                    'schema' => $property,
                ];
            }

            if ($e['response'] === 'inertia') {
                $parameters[] = ['$ref' => '#/components/parameters/Inertia'];
                $parameters[] = ['$ref' => '#/components/parameters/InertiaVersion'];
            }
        }

        return $parameters;
    }

    private function requestBody(array $e): ?array
    {
        if ($e['method'] === 'GET' || ($e['rules'] === [] && ! $e['body'])) {
            return null;
        }

        $schema = $this->schemas->build($e['rules']);
        foreach ($e['body'] ?? [] as $name => $value) {
            // Curated bodies may name fields that are validated in a service: describe them by example.
            $schema['properties']->{$name} ??= $this->schemas->fromExample($value);
        }

        $media = ['schema' => $schema];
        if ($e['body'] && ! $e['multipart']) {
            $media['example'] = $e['body'];
        }

        return [
            'required' => isset($schema['required']),
            'content' => [$e['multipart'] ? 'multipart/form-data' : 'application/json' => $media],
        ];
    }

    private function responses(array $e): array
    {
        $ref = fn (string $name) => ['$ref' => '#/components/responses/'.$name];

        $responses = match (true) {
            $e['response'] === 'inertia' && $e['method'] === 'GET' => ['200' => $ref(self::PAGE)],
            $e['response'] === 'json' => ['200' => $ref('Json')],
            $e['response'] === 'file' && $e['method'] === 'GET' => ['200' => $ref('File')],
            $e['method'] === 'GET' && $e['response'] !== 'redirect' => ['200' => $ref('Html')],
            default => ['302' => $ref('Redirect')],
        };

        if (in_array($e['auth'], ['session', 'platform'], true)) {
            $responses['401'] = $ref('Unauthenticated');
        }
        if ($e['permissions'] || $e['capabilities']) {
            $responses['403'] = $ref('Forbidden');
        }
        if ($e['params']) {
            $responses['404'] = $ref('NotFound');
        }
        if ($e['method'] !== 'GET') {
            $responses['419'] = $ref('CsrfMismatch');
        }
        if ($e['rules'] !== []) {
            $responses['422'] = $ref('ValidationError');
        }
        if (Str::contains(implode(' ', $e['flags']), 'throttle')) {
            $responses['429'] = $ref('TooManyRequests');
        }

        return $responses;
    }

    private function security(array $e): array
    {
        $write = $e['method'] !== 'GET' && ! $e['stateless'];

        return match ($e['auth']) {
            'session' => [$write ? ['tenantSession' => [], 'xsrf' => []] : ['tenantSession' => []]],
            'platform' => [$write ? ['platformSession' => [], 'xsrf' => []] : ['platformSession' => []]],
            'webhook' => str_ends_with($e['path'], '/xendit') ? [['xenditCallbackToken' => []]] : [],
            default => $write ? [['xsrf' => []]] : [],
        };
    }

    private function operationId(array $e, string $verb, array &$ids): string
    {
        $id = $e['name'] ?: trim(preg_replace('/[^a-z0-9]+/i', '.', ($e['surface'] === 'central' ? 'central' : '').$e['path']), '.');
        if (count($e['methods']) > 1 || isset($ids[$id])) {
            $id .= '.'.$verb;
        }
        $base = $id;
        for ($n = 2; isset($ids[$id]); $n++) {
            $id = $base.'.'.$n;
        }
        $ids[$id] = true;

        return $id;
    }

    /** The defaults are the local development hosts: "Try it" works when the docs are opened on the same host. */
    private function servers(string $surface): array
    {
        $scheme = ['default' => 'http', 'enum' => ['http', 'https']];
        $domain = ['default' => 'localhost:8000', 'description' => 'Domain dasar platform'];

        return $surface === 'central'
            ? [['url' => '{scheme}://{domain}', 'description' => 'Host pusat (platform)', 'variables' => compact('scheme', 'domain')]]
            : [['url' => '{scheme}://{tenant}.{domain}', 'description' => 'Host tenant', 'variables' => compact('scheme', 'domain') + ['tenant' => ['default' => 'demo', 'description' => 'Slug tenant']]]];
    }

    private function components(array $inferred): array
    {
        $json = fn (array $schema) => ['application/json' => ['schema' => $schema]];
        $message = ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]];

        $schemas = $inferred['schemas'] ?? [];
        foreach (array_keys($schemas) as $name) {
            // Tenant models have no table on the central connection used for inference (see scrambleSpec()).
            $schemas[$name] = ['type' => 'object', 'title' => $name, 'additionalProperties' => true];
        }

        return [
            'schemas' => $schemas ?: new stdClass,
            'parameters' => [
                'Inertia' => ['name' => 'X-Inertia', 'in' => 'header', 'required' => false, 'description' => '`true`: jawab props halaman sebagai JSON, bukan HTML.', 'schema' => ['type' => 'string', 'enum' => ['true']]],
                'InertiaVersion' => ['name' => 'X-Inertia-Version', 'in' => 'header', 'required' => false, 'description' => 'Versi aset; bila berbeda jawabannya 409.', 'schema' => ['type' => 'string']],
            ],
            'responses' => ($inferred['responses'] ?? []) + [
                self::PAGE => ['description' => 'Halaman Inertia: JSON bila `X-Inertia: true`, selain itu HTML.', 'content' => $json([
                    'type' => 'object',
                    'required' => ['component', 'props', 'url', 'version'],
                    'properties' => [
                        'component' => ['type' => 'string'],
                        'props' => ['type' => 'object', 'additionalProperties' => true],
                        'url' => ['type' => 'string'],
                        'version' => ['type' => ['string', 'null']],
                    ],
                ]) + ['text/html' => ['schema' => ['type' => 'string']]]],
                'Json' => ['description' => 'JSON', 'content' => $json(['type' => 'object', 'additionalProperties' => true])],
                'File' => ['description' => 'File (PDF, gambar, atau unduhan)', 'content' => ['application/octet-stream' => ['schema' => ['type' => 'string', 'format' => 'binary']]]],
                'Html' => ['description' => 'Halaman atau isi lain', 'content' => ['text/html' => ['schema' => ['type' => 'string']]]],
                'Redirect' => ['description' => 'Berhasil: dialihkan ke halaman berikutnya (pesan ada di props `flash`).', 'headers' => ['Location' => ['schema' => ['type' => 'string']]]],
                'Unauthenticated' => ['description' => 'Belum login (JSON). Tanpa `Accept: application/json`: 302 ke halaman login.', 'content' => $json($message)],
                'Forbidden' => ['description' => 'Permission atau capability tidak dimiliki', 'content' => $json($message)],
                'NotFound' => ['description' => 'Data tidak ada, atau milik outlet lain', 'content' => $json($message)],
                'CsrfMismatch' => ['description' => '`X-XSRF-TOKEN` tidak ada atau kedaluwarsa', 'content' => $json($message)],
                'TooManyRequests' => ['description' => 'Terlalu banyak request', 'content' => $json($message)],
                'ValidationError' => ['description' => 'Validasi gagal', 'content' => $json([
                    'type' => 'object',
                    'properties' => ['message' => ['type' => 'string'], 'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]]],
                ])],
            ],
            'securitySchemes' => [
                'tenantSession' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session', 'description' => 'Cookie sesi dari `POST /login` di host tenant (nama cookie mengikuti `SESSION_COOKIE`).'],
                'platformSession' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session', 'description' => 'Cookie sesi dari `POST /platform/login` di host pusat.'],
                'xsrf' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-XSRF-TOKEN', 'description' => 'Isi cookie `XSRF-TOKEN` (URL-decoded).'],
                'xenditCallbackToken' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-CALLBACK-TOKEN', 'description' => 'Token callback Xendit milik tenant.'],
            ],
        ];
    }

    private function scrambleSpec(): array
    {
        $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

        // Scramble reads model columns from the default connection, which is a tenant database once tenancy
        // is initialized. Always infer on central, so the document does not depend on where it is rendered.
        // A connection of its own: Scramble runs the rules() of a FormRequest and ignores a query that fails
        // there (a tenant table on central), which would abort a transaction the caller has open.
        config(['database.connections.api_docs' => config('database.connections.central')]);

        try {
            $spec = DB::usingConnection('api_docs', fn () => ($this->scramble)($config));
        } finally {
            DB::purge('api_docs');
        }

        return json_decode(json_encode($spec), true);
    }
}
