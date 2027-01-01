<?php

namespace App\Support\ApiDocs;

use Illuminate\Support\Str;

/**
 * Postman collection (v2.1) and a local environment. Dashboard routes are Laravel web routes: the
 * collection scripts keep the session cookie's XSRF token per host and the Inertia asset version, so
 * every request can be sent on its own after logging in.
 */
class PostmanRenderer
{
    public const COLLECTION_ID = '5f1d7c2a-8e43-4b8f-9c0e-6a2d3b9f4e71';

    public const PREREQUEST = <<<'JS'
// PO-Keun: CSRF dan versi Inertia untuk sesi Laravel (lihat docs/api/endpoints/README.md).
const raw = pm.variables.replaceIn(pm.request.url.toString());
const origin = (raw.match(/^https?:\/\/[^/]+/) || [''])[0];
const host = origin.replace(/^https?:\/\//, '');
pm.variables.set('xsrf_token', pm.collectionVariables.get('xsrf:' + host) || '');

const parseVersion = (html) => {
  const m = html.match(/data-page="([^"]+)"/);
  if (!m) return null;
  const json = m[1].replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
  try { return JSON.parse(json).version || ''; } catch (e) { return null; }
};

if (pm.request.headers.has('X-Inertia') && !pm.collectionVariables.get('inertia_version')) {
  const loginPath = raw.includes('/platform') ? '/platform/login' : '/login';
  pm.sendRequest({ url: origin + loginPath, method: 'GET', header: { Accept: 'text/html' } }, (err, res) => {
    if (err || !res) return;
    const version = parseVersion(res.text());
    if (version !== null) pm.collectionVariables.set('inertia_version', version);
    res.headers.each((h) => {
      const m = h.key.toLowerCase() === 'set-cookie' && /^XSRF-TOKEN=([^;]+)/.exec(h.value);
      if (m) { pm.collectionVariables.set('xsrf:' + host, decodeURIComponent(m[1])); pm.variables.set('xsrf_token', decodeURIComponent(m[1])); }
    });
  });
}
JS;

    public const TEST = <<<'JS'
// Simpan XSRF-TOKEN terbaru per host, dan versi Inertia dari halaman HTML.
const host = (pm.variables.replaceIn(pm.request.url.toString()).match(/^https?:\/\/([^/]+)/) || ['', ''])[1];
pm.response.headers.each((h) => {
  const m = h.key.toLowerCase() === 'set-cookie' && /^XSRF-TOKEN=([^;]+)/.exec(h.value);
  if (m) pm.collectionVariables.set('xsrf:' + host, decodeURIComponent(m[1]));
});
const type = pm.response.headers.get('Content-Type') || '';
if (type.includes('text/html')) {
  const m = pm.response.text().match(/data-page="([^"]+)"/);
  if (m) {
    try { pm.collectionVariables.set('inertia_version', JSON.parse(m[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&')).version || ''); } catch (e) {}
  }
}
if (pm.response.code === 409 && pm.response.headers.has('X-Inertia-Location')) {
  pm.collectionVariables.unset('inertia_version');
  console.warn('Versi aset Inertia berubah: kirim ulang request ini.');
}
if (pm.response.code === 419) console.warn('Token CSRF kedaluwarsa: kirim "GET /login" (atau "/platform/login") lalu ulangi.');
if (pm.response.code === 401) console.warn('Belum login: kirim request login di folder Autentikasi.');
JS;

    public function __construct(private readonly ExampleBuilder $examples) {}

    public function collection(array $features, array $catalog): array
    {
        $folders = [];
        foreach ($features as $feature) {
            $folders[] = [
                'name' => $feature['title'],
                'description' => $feature['description'] ?? '',
                'item' => array_map(fn ($e) => $this->item($e), $feature['endpoints']),
            ];
        }

        return [
            'info' => [
                '_postman_id' => self::COLLECTION_ID,
                'name' => $catalog['postman']['name'] ?? 'API',
                'description' => $catalog['postman']['description'] ?? '',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'event' => [
                ['listen' => 'prerequest', 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", self::PREREQUEST)]],
                ['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", self::TEST)]],
            ],
            'variable' => [
                ['key' => 'inertia_version', 'value' => ''],
            ],
            'item' => $folders,
        ];
    }

    public function environment(array $features, array $catalog): array
    {
        $values = $catalog['postman']['environment'] ?? [];
        foreach ($features as $feature) {
            foreach ($feature['endpoints'] as $e) {
                foreach ($e['params'] as $param) {
                    $values[Str::snake($param['name'])] ??= '1';
                }
                $used = [$e['body'], $e['query'], $e['headers']];
                array_walk_recursive($used, function ($value) use (&$values) {
                    if (is_string($value) && preg_match_all('/\{\{([a-z0-9_]+)\}\}/i', $value, $m)) {
                        foreach ($m[1] as $name) {
                            $values[$name] ??= '1';
                        }
                    }
                });
            }
        }
        ksort($values);

        return [
            'id' => '0c6b1f3e-2d4a-4e8b-b5a7-91f2c3d4e5a6',
            'name' => $catalog['postman']['environment_name'] ?? 'local',
            'values' => array_map(fn ($key) => [
                'key' => $key,
                'value' => (string) $values[$key],
                'type' => str_contains($key, 'password') || str_contains($key, 'key') || str_contains($key, 'token') ? 'secret' : 'default',
                'enabled' => true,
            ], array_keys($values)),
            '_postman_variable_scope' => 'environment',
        ];
    }

    private function item(array $e): array
    {
        $base = $e['surface'] === 'central' ? '{{central_url}}' : '{{tenant_url}}';
        $segments = [];
        foreach (explode('/', ltrim($e['path'], '/')) as $segment) {
            if (preg_match('/^\{(\w+)\?\}$/', $segment)) {
                continue; // optional segment: left out, see the description
            }
            $segments[] = preg_replace_callback('/^\{(\w+)\}$/', fn ($m) => '{{'.Str::snake($m[1]).'}}', $segment);
        }
        $segments = array_values(array_filter($segments, 'strlen'));

        $method = $e['method'];
        $request = [
            'method' => $method,
            'header' => $this->headers($e),
            'url' => [
                'raw' => $base.'/'.implode('/', $segments).($e['query'] ? '?'.urldecode(http_build_query($e['query'])) : ''),
                'host' => [$base],
                'path' => $segments,
            ],
            'description' => $this->description($e),
        ];

        if ($e['query']) {
            $request['url']['query'] = array_map(fn ($k, $v) => ['key' => (string) $k, 'value' => is_scalar($v) ? (string) $v : json_encode($v)], array_keys($e['query']), $e['query']);
        }

        $body = $e['body'];
        if ($method !== 'GET' && $body !== [] && $body !== null) {
            if ($e['multipart']) {
                if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
                    // PHP only parses multipart bodies on POST: Laravel reads the real method from _method.
                    $request['method'] = 'POST';
                    $body = ['_method' => $method] + $body;
                }
                $request['body'] = ['mode' => 'formdata', 'formdata' => $this->formdata($body)];
            } else {
                $request['body'] = [
                    'mode' => 'raw',
                    'raw' => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'options' => ['raw' => ['language' => 'json']],
                ];
            }
        }

        $item = ['name' => implode('|', $e['methods']).' '.$e['path'].' · '.$e['summary'], 'request' => $request];

        if ($method !== 'GET') {
            $item['protocolProfileBehavior'] = ['followRedirects' => false];
        }

        $events = [];
        if ($e['prerequest']) {
            $events[] = ['listen' => 'prerequest', 'script' => ['type' => 'text/javascript', 'exec' => $e['prerequest']]];
        }
        if ($e['test']) {
            $events[] = ['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => $e['test']]];
        }
        if ($events) {
            $item['event'] = $events;
        }

        return $item;
    }

    private function headers(array $e): array
    {
        $headers = [];
        if ($e['response'] === 'inertia' && $e['method'] === 'GET' && ! $e['stateless']) {
            $headers['X-Inertia'] = 'true';
            $headers['X-Inertia-Version'] = '{{inertia_version}}';
            $headers['X-Requested-With'] = 'XMLHttpRequest';
            $headers['Accept'] = 'text/html, application/xhtml+xml';
        } else {
            $headers['Accept'] = 'application/json';
        }

        if ($e['method'] !== 'GET' && ! $e['stateless']) {
            $headers['X-XSRF-TOKEN'] = '{{xsrf_token}}';
            $headers['X-Requested-With'] = 'XMLHttpRequest';
        }

        if ($e['method'] !== 'GET' && ! $e['multipart'] && $e['body'] !== [] && $e['body'] !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        foreach ($e['headers'] as $key => $value) {
            $headers[$key] = $value;
        }

        return array_map(fn ($k, $v) => ['key' => $k, 'value' => $v], array_keys($headers), $headers);
    }

    private function formdata(array $body, string $prefix = ''): array
    {
        $fields = [];
        foreach ($body as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';
            if ($value === ExampleBuilder::FILE) {
                $fields[] = ['key' => $name, 'type' => 'file', 'src' => [], 'description' => 'Pilih file'];
            } elseif (is_array($value)) {
                $fields = array_merge($fields, $value === [] ? [['key' => $name.'[]', 'value' => '', 'type' => 'text', 'disabled' => true]] : $this->formdata($value, $name));
            } else {
                $fields[] = ['key' => $name, 'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => 'text'];
            }
        }

        return $fields;
    }

    private function description(array $e): string
    {
        $lines = [$e['summary'], ''];
        $lines[] = '**Route:** '.($e['name'] ?? '(tanpa nama)').' · '.$e['action'];
        if ($e['permissions']) {
            $lines[] = '**Permission:** '.implode(', ', $e['permissions']);
        }
        if ($e['capabilities']) {
            $lines[] = '**Capability:** '.implode(', ', $e['capabilities']);
        }
        if ($e['flags']) {
            $lines[] = '**Syarat:** '.implode(', ', $e['flags']);
        }
        foreach ($e['params'] as $param) {
            if ($param['optional']) {
                $lines[] = "**Opsional:** segmen `{{$param['name']}}` tidak dipasang di URL; tambahkan bila perlu.";
            }
        }
        if ($e['notes']) {
            $lines[] = '';
            $lines[] = $e['notes'];
        }
        if ($e['rules']) {
            $lines[] = '';
            $lines[] = '| Field | Aturan |';
            $lines[] = '|---|---|';
            foreach ($e['rules'] as $field => $rules) {
                $lines[] = '| `'.$field.'` | '.str_replace('|', '\|', implode(', ', $rules)).' |';
            }
        }

        return implode("\n", $lines);
    }
}
