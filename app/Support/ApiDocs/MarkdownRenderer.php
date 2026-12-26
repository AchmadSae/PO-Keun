<?php

namespace App\Support\ApiDocs;

/** One Markdown page per feature plus an index (docs/api/endpoints). */
class MarkdownRenderer
{
    private const AUTH = [
        'session' => 'login tenant (sesi)',
        'platform' => 'login operator platform (sesi)',
        'guest' => 'tamu (belum login)',
        'public' => 'publik',
        'webhook' => 'provider pembayaran (signature/token)',
    ];

    private const RESPONSE = [
        'inertia' => 'halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`',
        'json' => 'JSON',
        'redirect' => 'redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`',
        'file' => 'file (PDF/unduhan)',
        'html' => 'HTML',
        'unknown' => 'lihat controller',
    ];

    /** @return array<string, string> file name => contents */
    public function render(array $features, array $catalog): array
    {
        $files = [];
        $index = [];
        foreach ($features as $i => $feature) {
            $file = sprintf('%02d-%s.md', $i + 1, $feature['key']);
            $files[$file] = $this->feature($feature);
            $index[] = sprintf('| [%s](%s) | %s | %d |', $feature['title'], $file, $feature['module'] ?? '-', count($feature['endpoints']));
        }

        $total = array_sum(array_map(fn ($f) => count($f['endpoints']), $features));
        $files['README.md'] = $this->lines([
            '# Dokumentasi endpoint',
            '',
            '> Dibuat oleh `php artisan docs:api` dari route, middleware, aturan validasi dan `docs/api/catalog.json`. Jangan diedit manual: ubah kode atau catalog, lalu jalankan ulang (atau `/dev sync_docs`).',
            '',
            $catalog['intro'] ?? '',
            '',
            "Total: **{$total} endpoint**. Koleksi Postman: [`postman/PO-Keun.postman_collection.json`](../../../postman/PO-Keun.postman_collection.json), environment: [`postman/PO-Keun.local.postman_environment.json`](../../../postman/PO-Keun.local.postman_environment.json).",
            '',
            '| Fitur | Modul | Endpoint |',
            '|---|---|---|',
            ...$index,
            '',
        ]);

        return $files;
    }

    private function feature(array $feature): string
    {
        $out = [
            "# {$feature['title']}",
            '',
            '> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.',
            '',
        ];
        if (! empty($feature['description'])) {
            $out[] = $feature['description'];
            $out[] = '';
        }

        $out[] = '| Method | Path | Ringkasan | Akses |';
        $out[] = '|---|---|---|---|';
        foreach ($feature['endpoints'] as $e) {
            $out[] = sprintf('| %s | `%s` | %s | %s |', implode('/', $e['methods']), $e['path'], $this->cell($e['summary']), $this->cell($this->access($e, true)));
        }
        $out[] = '';

        foreach ($feature['endpoints'] as $e) {
            $out = array_merge($out, $this->endpoint($e));
        }

        return $this->lines($out);
    }

    private function endpoint(array $e): array
    {
        $base = $e['surface'] === 'central' ? '{central_url}' : '{tenant_url}';
        $out = [
            sprintf('## %s %s', implode('|', $e['methods']), $e['path']),
            '',
            $e['summary'],
            '',
            sprintf('- **URL:** `%s%s`', $base, $e['path']),
            sprintf('- **Route:** %s · `%s`', $e['name'] ? '`'.$e['name'].'`' : '(tanpa nama)', $e['action']),
            '- **Akses:** '.$this->access($e),
            '- **Respon:** '.(self::RESPONSE[$e['response']] ?? $e['response']),
        ];

        if ($e['params'] !== []) {
            $out[] = '- **Parameter path:** '.implode(', ', array_map(fn ($p) => '`'.$p['name'].'`'.($p['optional'] ? ' (opsional)' : ''), $e['params']));
        }
        if ($e['form_request']) {
            $out[] = "- **Validasi:** `{$e['form_request']}`";
        }
        $out[] = '';

        if (! empty($e['notes'])) {
            $out[] = $e['notes'];
            $out[] = '';
        }

        if ($e['rules'] !== []) {
            $out[] = '| Field | Aturan |';
            $out[] = '|---|---|';
            foreach ($e['rules'] as $field => $rules) {
                $out[] = sprintf('| `%s` | %s |', $field, $this->cell(implode(', ', $rules) ?: '-'));
            }
            $out[] = '';
        }

        if ($e['query'] !== []) {
            $out[] = 'Contoh query:';
            $out[] = '';
            $out[] = '```';
            $out[] = '?'.http_build_query($e['query']);
            $out[] = '```';
            $out[] = '';
        }

        if ($e['body'] !== [] && $e['body'] !== null) {
            $out[] = $e['multipart'] ? 'Contoh body (multipart/form-data; `'.ExampleBuilder::FILE.'` = pilih file):' : 'Contoh body (JSON):';
            $out[] = '';
            $out[] = '```json';
            $out[] = json_encode($e['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $out[] = '```';
            $out[] = '';
        }

        return $out;
    }

    /** Flags every dashboard route has; the summary table leaves them out (see README). */
    private const COMMON_FLAGS = ['email terverifikasi', 'langganan aktif'];

    private function access(array $e, bool $compact = false): string
    {
        $parts = [self::AUTH[$e['auth']] ?? $e['auth']];
        foreach ($e['permissions'] as $permission) {
            $parts[] = "permission `{$permission}`";
        }
        foreach ($e['capabilities'] as $capability) {
            $parts[] = "capability `{$capability}`";
        }
        foreach ($e['flags'] as $flag) {
            if (! $compact || ! in_array($flag, self::COMMON_FLAGS, true)) {
                $parts[] = $flag;
            }
        }

        return implode(' · ', $parts);
    }

    private function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\|', ' '], $text);
    }

    private function lines(array $lines): string
    {
        return rtrim(implode("\n", $lines))."\n";
    }
}
