<?php

namespace App\Support\ApiDocs;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;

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

    /** Status of an /api/v1 error => what it means and the `code` values it may carry (ADR-0008 §5). */
    public const API_ERRORS = [
        401 => ['Belum login atau sesi berakhir', ['unauthenticated']],
        403 => ['Tidak boleh: izin, paket, password sekali pakai, atau langganan', ['forbidden', 'capability_unavailable', 'password_change_required', 'subscription_inactive']],
        404 => ['Data tidak ada, atau milik outlet lain', ['not_found']],
        410 => ['Sesi meja sudah berakhir', ['table_session_expired']],
        419 => ['`X-XSRF-TOKEN` tidak ada atau kedaluwarsa', ['csrf_token_mismatch']],
        422 => ['Validasi gagal (`errors` terisi) atau aturan bisnis menolak', [
            'validation_failed', 'shift_required', 'cart_empty', 'active_cart_exists', 'product_unavailable',
            'insufficient_stock', 'payment_gateway_unavailable', 'already_paid', 'table_session_closed',
        ]],
        423 => ['Perlu konfirmasi password terbaru', ['password_confirmation_required']],
        429 => ['Terlalu banyak request', ['too_many_requests']],
        503 => ['Toko tidak aktif', ['tenant_inactive']],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $inferredPaths = null;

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
                    $inferred = $endpoint['api'] ? $this->inferred($scramble['paths'], Str::after($path, '/api'), $verb) : null;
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
            // Scramble forgets this when an action adds fields with #[BodyParameter].
            if (isset($this->schemas->build($e['rules'])['required'])) {
                $body['required'] = true;
            }
            $operation['requestBody'] = $body;
        }

        $operation['responses'] = match (true) {
            self::isV1($e) => $this->v1Responses($e, $inferred['responses'] ?? []),
            default => $inferred['responses'] ?? $this->responses($e),
        };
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

    /**
     * The operation Scramble found for a route. It may name path parameters after the action's argument
     * ({crmCampaign} for {crm_campaign}), and documents only the first verb of a PUT/PATCH route.
     */
    private function inferred(array $paths, string $path, string $verb): ?array
    {
        $shape = fn (string $path) => preg_replace('/\{\w+\}/', '{}', $path);
        $this->inferredPaths ??= array_combine(array_map($shape, array_keys($paths)), $paths);

        $found = $this->inferredPaths[$shape($path)] ?? [];
        $operation = $found[$verb] ?? ($verb === 'patch' ? $found['put'] ?? null : null);
        if ($operation === null) {
            return null;
        }

        preg_match_all('/\{(\w+)\}/', $path, $names);
        $next = 0;
        foreach ($operation['parameters'] ?? [] as $i => $parameter) {
            if (($parameter['in'] ?? null) === 'path') {
                $operation['parameters'][$i]['name'] = $names[1][$next++];
            }
        }

        return $operation;
    }

    private static function isV1(array $e): bool
    {
        return str_starts_with($e['path'], '/api/v1/');
    }

    /** The success response Scramble inferred, plus the error format of ADR-0008 for every status the route can answer. */
    private function v1Responses(array $e, array $inferred): array
    {
        $responses = array_filter($inferred, fn ($status) => (int) $status < 400, ARRAY_FILTER_USE_KEY);

        if ($e['media']) {
            $binary = ['schema' => ['type' => 'string', 'format' => 'binary']];
            $responses = ['200' => ['description' => 'File', 'content' => array_fill_keys($e['media'], $binary)]];
        }

        if ($this->isPaginated($e)) {
            foreach ($responses as $status => $response) {
                $schema = &$responses[$status]['content']['application/json']['schema'];
                $schema['properties'] += ['links' => ['$ref' => '#/components/schemas/PaginationLinks'], 'meta' => ['$ref' => '#/components/schemas/PaginationMeta']];
                $schema['required'] = ['data', 'links', 'meta'];
                unset($schema);
            }
        }

        $flags = implode(' ', $e['flags']);
        $errors = array_keys(array_filter([
            401 => $e['auth'] === 'session',
            403 => $e['auth'] === 'session' || $e['capabilities'] !== [],
            404 => $e['params'] !== [],
            419 => $e['method'] !== 'GET',
            422 => $e['method'] !== 'GET' || $e['rules'] !== [] || in_array('shift kasir aktif', $e['flags'], true),
            423 => Str::contains($flags, 'konfirmasi password'),
            429 => Str::contains($flags, ['throttle', 'bot guard']),
        ]));
        $errors = [...$errors, ...$e['errors'], ...array_filter(array_keys($inferred), fn ($status) => (int) $status >= 400)];
        foreach ($errors as $status) {
            $responses[(string) $status] = ['$ref' => '#/components/responses/Api'.(isset(self::API_ERRORS[(int) $status]) ? $status : 'Error')];
        }
        $responses['default'] = ['$ref' => '#/components/responses/ApiError'];

        return $responses;
    }

    /** Lists go through App\Support\Api\Pagination, in the action itself or in a helper of its controller. */
    private function isPaginated(array $e): bool
    {
        if ($e['method'] !== 'GET' || $e['action_class'] === null) {
            return false;
        }

        $source = function (string $method) use ($e): string {
            $reflection = new ReflectionMethod($e['action_class'], $method);

            return implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        };

        $action = $source(Str::after($e['action'], '@'));
        preg_match_all('/\$this->(\w+)\(/', $action, $helpers);

        return Str::contains($action.implode('', array_map($source, array_unique($helpers[1]))), 'Pagination::');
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

        return [
            'schemas' => ($inferred['schemas'] ?? []) + $this->apiSchemas(),
            'parameters' => [
                'Inertia' => ['name' => 'X-Inertia', 'in' => 'header', 'required' => false, 'description' => '`true`: jawab props halaman sebagai JSON, bukan HTML.', 'schema' => ['type' => 'string', 'enum' => ['true']]],
                'InertiaVersion' => ['name' => 'X-Inertia-Version', 'in' => 'header', 'required' => false, 'description' => 'Versi aset; bila berbeda jawabannya 409.', 'schema' => ['type' => 'string']],
            ],
            'responses' => ($inferred['responses'] ?? []) + $this->apiErrorResponses() + [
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

    private function apiSchemas(): array
    {
        $url = ['type' => ['string', 'null']];
        $number = ['type' => 'integer'];
        $position = ['type' => ['integer', 'null']];
        $object = fn (array $properties, array $optional = []) => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_values(array_diff(array_keys($properties), $optional)),
        ];

        return [
            'ApiError' => $object([
                'message' => ['type' => 'string', 'description' => 'Pesan untuk pengguna.'],
                'code' => ['type' => 'string', 'description' => 'Kode untuk program. Selain kode di tiap status: `bad_request` dan `server_error`.'],
                'errors' => ['type' => 'object', 'description' => 'Hanya pada `validation_failed`: pesan per field.', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
            ], ['errors']),
            'PaginationLinks' => $object(['first' => $url, 'last' => $url, 'prev' => $url, 'next' => $url]),
            'PaginationMeta' => $object([
                'current_page' => $number, 'from' => $position, 'last_page' => $number,
                'links' => ['type' => 'array', 'items' => $object(['url' => $url, 'label' => ['type' => 'string'], 'page' => $position, 'active' => ['type' => 'boolean']], ['page'])],
                'path' => $url, 'per_page' => $number, 'to' => $position, 'total' => $number,
            ]),
        ];
    }

    private function apiErrorResponses(): array
    {
        $error = ['$ref' => '#/components/schemas/ApiError'];
        $responses = ['ApiError' => ['description' => 'Error lain, dengan format yang sama', 'content' => ['application/json' => ['schema' => $error]]]];
        foreach (self::API_ERRORS as $status => [$description, $codes]) {
            $responses['Api'.$status] = ['description' => $description, 'content' => ['application/json' => ['schema' => [
                'allOf' => [$error, ['type' => 'object', 'properties' => ['code' => ['type' => 'string', 'enum' => $codes]]]],
            ]]]];
        }

        return $responses;
    }

    private function scrambleSpec(): array
    {
        $config = Scramble::getGeneratorConfig(Scramble::DEFAULT_API);

        // Scramble reads model columns from the default connection. Infer on an empty copy of the tenant schema,
        // so the types of tenant models are known and the document does not depend on where it is rendered.
        // A connection of its own: Scramble runs the rules() of a FormRequest and ignores a query that fails
        // there, which would abort a transaction the caller has open.
        $schema = 'api_docs_'.Str::lower(Str::random(10));
        config(['database.connections.api_docs' => ['search_path' => $schema] + config('database.connections.central')]);

        try {
            DB::connection('api_docs')->statement("create schema {$schema}");
            $migrator = app('migrator');
            $spec = DB::usingConnection('api_docs', function () use ($migrator, $config) {
                $migrator->usingConnection('api_docs', function () use ($migrator) {
                    $migrator->getRepository()->createRepository();
                    $migrator->run([database_path('migrations/tenant')]);
                });

                return ($this->scramble)($config);
            });
        } finally {
            DB::connection('api_docs')->statement("drop schema if exists {$schema} cascade");
            DB::purge('api_docs');
        }

        return self::keepEmptySchemas(json_decode(json_encode($spec), true));
    }

    /** "Any value" is {} in Scramble's document and [] after decoding, which is no valid schema. */
    private static function keepEmptySchemas(array $node): array
    {
        foreach ($node as $key => $value) {
            $node[$key] = match (true) {
                $key === 'additionalProperties' && $value === [] => true,
                is_array($value) => self::keepEmptySchemas($value),
                default => $value,
            };
        }

        return $node;
    }
}
