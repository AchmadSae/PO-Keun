<?php

namespace App\Support\ApiDocs;

use Illuminate\Support\Str;
use ReflectionMethod;
use RuntimeException;

/**
 * The runnable API test collection (P6-13) from docs/api/scenarios.json: ordered steps that name an
 * endpoint of the EndpointCatalog, with their request, the variables they save and what they expect.
 * Two folders are generated: every protected endpoint without a session, and every page without
 * parameters. Each top-level folder logs in by itself and can run alone (`newman --folder`).
 *
 * Step: {"call": "POST /dashboard/x", "title", "params", "query", "headers", "body", "multipart",
 *        "status": 200, "location": "regex", "errors": ["field"], "check": {"path": expected},
 *        "save": {"var": "path"}, "wait": ms, "known_issue": "..."}
 * Paths: `props.items.data.[name={{x}}].id`; `@location:regex` and `@header:Name` read the response.
 */
class ScenarioRenderer
{
    public const SOURCE = 'docs/api/scenarios.json';

    public const FILE = 'postman/PO-Keun.tests.postman_collection.json';

    private const HARNESS = <<<'JS'

// --- Ekspektasi langkah (docs/api/scenarios.json) ---
const step = JSON.parse(pm.variables.get('step') || 'null');
if (step) {
  const resolve = (v) => JSON.parse(pm.variables.replaceIn(JSON.stringify(v)));
  let json = null;
  try { json = pm.response.json(); } catch (e) {}
  const location = pm.response.headers.get('Location') || '';

  const read = (path) => {
    if (path.startsWith('@location:')) return (location.match(new RegExp(path.slice(10))) || [])[1];
    if (path.startsWith('@header:')) return pm.response.headers.get(path.slice(8));
    // Dots inside [key=value] belong to the value.
    return (path.match(/\[[^\]]*\]|[^.]+/g) || []).reduce((node, key) => {
      if (node === null || node === undefined) return undefined;
      const find = key.match(/^\[([^=]+)=(.*)\]$/);
      if (find) return Object.values(node).find((row) => row && String(row[find[1]]) === find[2]);
      return key === 'length' ? node.length : node[key];
    }, json);
  };
  const same = (actual, expected) => (typeof expected === 'string' && actual !== null && typeof actual !== 'object' ? String(actual) === expected : JSON.stringify(actual) === JSON.stringify(expected));
  const label = step.known_issue ? `[BUG DIKETAHUI: ${step.known_issue}] ` : '';

  pm.test(`${label}status ${step.status}`, () => pm.expect(pm.response.code, pm.response.text().slice(0, 300)).to.equal(step.status));
  if (step.component) pm.test(`komponen ${step.component}`, () => pm.expect(json && json.component).to.equal(step.component));
  if (step.type) pm.test(`Content-Type ${step.type}`, () => pm.expect(pm.response.headers.get('Content-Type') || '').to.include(step.type));
  if (step.location) pm.test(`Location ${step.location}`, () => pm.expect(location).to.match(new RegExp(resolve(step.location))));
  (step.errors || []).forEach((field) => pm.test(`error ${field}`, () => pm.expect(json && json.errors, 'errors').to.have.property(field)));

  Object.entries(resolve(step.check || {})).forEach(([path, expected]) => pm.test(`${path} = ${JSON.stringify(expected)}`, () => {
    const actual = read(path);
    const message = `nilai: ${JSON.stringify(actual)}`.slice(0, 300);
    if (expected !== null && typeof expected === 'object' && !Array.isArray(expected)) {
      if ('exists' in expected) pm.expect(actual !== undefined && actual !== null, message).to.equal(expected.exists);
      if ('gte' in expected) pm.expect(Number(actual), message).to.be.at.least(Number(expected.gte));
      if ('match' in expected) pm.expect(String(actual), message).to.match(new RegExp(expected.match));
      if ('delta' in expected) pm.expect(Number(actual), message).to.equal(Number(expected.from) + expected.delta);
    } else {
      pm.expect(same(actual, expected), message).to.equal(true);
    }
  }));

  Object.entries(resolve(step.save || {})).forEach(([name, path]) => {
    const value = read(path);
    pm.test(`simpan ${name}`, () => pm.expect(value, path).to.not.be.oneOf([undefined, null]));
    if (value !== undefined && value !== null) pm.collectionVariables.set(name, String(value));
  });
}
JS;

    private const VARIABLES = <<<'JS'
// Nilai unik per run, supaya koleksi bisa dijalankan berulang di tenant yang sama.
if (!pm.collectionVariables.get('run_id')) {
  const now = Date.now();
  pm.collectionVariables.set('run_id', now.toString(36) + Math.random().toString(36).slice(2, 5));
  pm.collectionVariables.set('run_digits', String(now).slice(-9) + String(Math.floor(Math.random() * 90) + 10));
  pm.collectionVariables.set('today', new Date(now).toISOString().slice(0, 10));
  pm.collectionVariables.set('next_month', new Date(now + 30 * 864e5).toISOString().slice(0, 10));
  pm.collectionVariables.set('tomorrow_time', new Date(now + 864e5).toISOString().slice(0, 16));
}
JS;

    /** Same actor names as in scenarios.json: login page, login endpoint, e-mail and password variables. */
    private const ACTORS = [
        'admin' => ['GET /login', 'POST /login', '{{tenant_email}}', '{{tenant_password}}'],
        'owner' => ['GET /login', 'POST /login', '{{owner_email}}', '{{owner_password}}'],
        'cashier' => ['GET /login', 'POST /login', '{{cashier_email}}', '{{cashier_password}}'],
        'platform' => ['GET central:/platform/login', 'POST central:/platform/login', '{{platform_email}}', '{{platform_password}}'],
    ];

    /** @var array<string, array<string, mixed>> */
    private array $endpoints = [];

    public static function source(): array
    {
        return json_decode(file_get_contents(base_path(self::SOURCE)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function render(array $endpoints, array $source): array
    {
        $folders = [];
        foreach ($this->groups($endpoints, $source) as $group) {
            $items = [];
            foreach ($group['steps'] as $i => $step) {
                $items[] = $this->item($step, $group, $i + 1);
            }
            $folders[] = ['name' => $group['name'], 'description' => $group['description'] ?? '', 'item' => $items];
        }

        $script = fn (string $listen, string $code) => ['listen' => $listen, 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", $code)]];

        return [
            'info' => [
                '_postman_id' => '8d2f5b6c-3a17-4c9e-b1d4-7e60f2a9c358',
                'name' => $source['name'],
                'description' => $source['description'],
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'event' => [
                $script('prerequest', self::VARIABLES."\n".PostmanRenderer::PREREQUEST),
                $script('test', PostmanRenderer::TEST.self::HARNESS),
            ],
            'variable' => array_map(
                fn ($key, $value) => ['key' => $key, 'value' => $value],
                array_keys($source['variables']),
                $source['variables'],
            ),
            'item' => $folders,
        ];
    }

    /**
     * Which endpoints a successful step (or one pinned to a known bug) covers. The generated "without a session" steps do not count:
     * they only show that the endpoint is closed.
     *
     * @return list<string>
     */
    public function covered(array $endpoints, array $source): array
    {
        $covered = [];
        foreach ($this->groups($endpoints, $source) as $group) {
            foreach ($group['steps'] as $step) {
                if ($step['status'] < 400 || isset($step['known_issue'])) {
                    $covered[$step['call']] = true;
                }
            }
        }

        return array_keys($covered);
    }

    /** @return list<array<string, mixed>> groups with complete steps */
    private function groups(array $endpoints, array $source): array
    {
        $this->endpoints = array_column($endpoints, null, 'key');

        $groups = [
            ['name' => 'Akses tanpa login (baca)', 'description' => 'Setiap GET yang butuh login menjawab 401 tanpa sesi.', 'steps' => $this->anonymous(true)],
            ['name' => 'Akses tanpa login (ubah)', 'description' => 'Setiap aksi yang butuh login menjawab 401 tanpa sesi.', 'steps' => $this->anonymous(false)],
            ['name' => 'Akses kasir', 'description' => 'Halaman dan aksi di luar permission kasir menjawab 403.', 'login' => 'cashier', 'steps' => $this->forbidden($source['cashier_permissions'])],
            ['name' => 'Halaman', 'description' => 'Semua GET tanpa parameter sebagai super-admin.', 'login' => 'admin', 'steps' => $this->pages($source['pages'])],
            ...$source['groups'],
        ];

        foreach ($groups as &$group) {
            if ($actor = $group['login'] ?? null) {
                array_unshift($group['steps'], ...$this->login($actor));
            }
            $group['steps'] = array_map($this->complete(...), $group['steps']);
        }

        return $groups;
    }

    private function login(string $actor): array
    {
        [$page, $login, $email, $password] = self::ACTORS[$actor] ?? throw new RuntimeException("Unknown actor {$actor}");
        if ($actor === 'platform') {
            return [
                ['call' => $page, 'title' => 'Halaman login operator'],
                ['call' => $login, 'title' => 'Login operator', 'body' => ['email' => $email, 'password' => $password], 'status' => 302, 'location' => '/platform$'],
            ];
        }

        return [
            ['call' => $page, 'title' => 'Halaman login', 'save' => ['bot_guard_token' => 'props.botGuard.token']],
            // The bot guard rejects a form sent within two seconds.
            ['call' => $login, 'title' => "Login {$actor}", 'wait' => 2100, 'body' => ['email' => $email, 'password' => $password, 'bot_guard_token' => '{{bot_guard_token}}'], 'status' => 302, 'location' => '/dashboard'],
        ];
    }

    private function anonymous(bool $read): array
    {
        $steps = [];
        foreach (['tenant' => 'GET /login', 'central' => 'GET central:/platform/login'] as $surface => $page) {
            $steps[] = ['call' => $page, 'title' => 'Cookie sesi dan CSRF'];
            foreach ($this->endpoints as $key => $endpoint) {
                if ($endpoint['surface'] === $surface && ($endpoint['method'] === 'GET') === $read && in_array($endpoint['auth'], ['session', 'platform'], true)) {
                    $steps[] = ['call' => $key, 'title' => 'tanpa login', 'status' => 401, 'body' => [], 'query' => [], 'params' => array_fill_keys(array_column($endpoint['params'], 'name'), '1'), 'json' => true];
                }
            }
        }

        return $steps;
    }

    private function forbidden(array $allowed): array
    {
        $steps = [];
        foreach ($this->endpoints as $key => $endpoint) {
            // One of the listed permissions is enough (permission:a|b).
            if ($endpoint['params'] === [] && $endpoint['permissions'] !== [] && array_intersect($endpoint['permissions'], $allowed) === []) {
                $steps[] = ['call' => $key, 'title' => 'sebagai kasir', 'status' => 403, 'body' => [], 'query' => [], 'json' => true];
            }
        }

        return $steps;
    }

    private function pages(array $overrides): array
    {
        $steps = [];
        foreach ($this->endpoints as $key => $endpoint) {
            if ($endpoint['method'] === 'GET' && $endpoint['surface'] === 'tenant' && in_array($endpoint['auth'], ['session', 'public'], true)
                && $endpoint['params'] === [] && ! (array_key_exists($key, $overrides) && $overrides[$key] === null)) {
                $steps[] = ['call' => $key, 'title' => 'buka halaman'] + ($overrides[$key] ?? []);
            }
        }

        return $steps;
    }

    private function complete(array $step): array
    {
        $endpoint = $this->endpoints[$step['call']] ?? throw new RuntimeException(self::SOURCE.": no route for \"{$step['call']}\"");
        $step += ['title' => $endpoint['summary'], 'status' => $endpoint['method'] === 'GET' || $endpoint['response'] === 'json' ? 200 : 302];

        if ($step['status'] === 200 && ! ($step['json'] ?? false) && ($component = $this->component($endpoint))) {
            $step['component'] ??= $component;
        }

        return $step;
    }

    private function item(array $step, array $group, int $number): array
    {
        $endpoint = $this->endpoints[$step['call']];

        $path = preg_replace_callback('/\{(\w+)(\??)\}/', function ($m) use ($step) {
            $value = $step['params'][$m[1]] ?? null;

            return $value !== null ? (string) $value : ($m[2] ? '' : '{{'.Str::snake($m[1]).'}}');
        }, $endpoint['path']);
        $base = $endpoint['surface'] === 'central' ? '{{central_url}}' : ($group['host'] ?? '{{tenant_url}}');
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        $query = $step['query'] ?? $endpoint['query'];

        $request = [
            'method' => $endpoint['method'],
            'header' => $this->headers($step, $endpoint, $base),
            'url' => ['raw' => $base.'/'.implode('/', $segments).($query ? '?'.urldecode(http_build_query($query)) : ''), 'host' => [$base], 'path' => $segments],
        ];
        if ($query) {
            $request['url']['query'] = array_map(fn ($k, $v) => ['key' => (string) $k, 'value' => (string) $v], array_keys($query), $query);
        }

        if ($endpoint['method'] !== 'GET' && ($body = $step['body'] ?? [])) {
            if ($step['multipart'] ?? false) {
                if ($endpoint['method'] !== 'POST') {
                    $request['method'] = 'POST'; // PHP only parses multipart bodies on POST
                    $body = ['_method' => $endpoint['method']] + $body;
                }
                $request['body'] = ['mode' => 'formdata', 'formdata' => array_map(
                    fn ($k, $v) => is_string($v) && str_starts_with($v, '@') ? ['key' => $k, 'type' => 'file', 'src' => substr($v, 1)] : ['key' => $k, 'type' => 'text', 'value' => (string) $v],
                    array_keys($body), $body)];
            } else {
                $request['body'] = ['mode' => 'raw', 'raw' => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'options' => ['raw' => ['language' => 'json']]];
            }
        }

        $expectation = array_intersect_key($step, array_flip(['status', 'component', 'type', 'location', 'errors', 'check', 'save', 'known_issue']));
        $script = ['pm.variables.set(\'step\', '.json_encode(json_encode($expectation, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).');'];
        if (isset($step['wait'])) {
            $script[] = "setTimeout(() => {}, {$step['wait']});";
        }
        array_push($script, ...($step['prerequest'] ?? []));

        return [
            'name' => sprintf('%03d %s %s · %s', $number, $endpoint['method'], $endpoint['path'], $step['title']),
            'event' => [['listen' => 'prerequest', 'script' => ['type' => 'text/javascript', 'exec' => $script]]],
            'request' => $request,
            'protocolProfileBehavior' => ['followRedirects' => false],
        ];
    }

    private function headers(array $step, array $endpoint, string $base): array
    {
        $inertia = $endpoint['method'] === 'GET' && ! $endpoint['stateless'] && ! ($step['json'] ?? false) && $endpoint['response'] !== 'json';
        $headers = $inertia
            ? ['Accept' => 'text/html, application/xhtml+xml', 'X-Inertia' => 'true', 'X-Inertia-Version' => '{{inertia_version}}']
            : ['Accept' => 'application/json'];

        if (! $endpoint['stateless']) {
            // back() answers to this page; it is cheap to render and open to every logged-in user.
            $headers += ['X-Requested-With' => 'XMLHttpRequest', 'Referer' => $base.($endpoint['surface'] === 'central' ? '/platform/login' : '/dashboard/access')];
            if ($endpoint['method'] !== 'GET') {
                $headers['X-XSRF-TOKEN'] = '{{xsrf_token}}';
            }
        }
        if ($endpoint['method'] !== 'GET' && ($step['body'] ?? []) && ! ($step['multipart'] ?? false)) {
            $headers['Content-Type'] = 'application/json';
        }
        $headers = ($step['headers'] ?? []) + $headers;

        return array_map(fn ($k, $v) => ['key' => $k, 'value' => $v], array_keys($headers), $headers);
    }

    /** The Inertia component of a page, when its action renders exactly one. */
    private function component(array $endpoint): ?string
    {
        if ($endpoint['method'] !== 'GET' || ! $endpoint['action_class']) {
            return null;
        }
        $method = Str::after($endpoint['action'], '@');
        if (! method_exists($endpoint['action_class'], $method)) {
            return null;
        }
        $reflection = new ReflectionMethod($endpoint['action_class'], $method);
        $source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        preg_match_all("/Inertia::render\(\s*'([^']+)'/", $source, $m);

        return count(array_unique($m[1])) === 1 ? $m[1][0] : null;
    }
}
