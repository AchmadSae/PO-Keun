<?php

namespace App\Support\ApiDocs;

use Illuminate\Support\Str;

/**
 * Builds an example request body from validation rules. Values are placeholders meant to be edited in
 * Postman: ids of existing records become {{variable}} (from `exists:<table>`), enums take their first
 * value, files become multipart file fields. Output is deterministic (no dates or random values from now).
 */
class ExampleBuilder
{
    public const FILE = '__file__';

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<string, mixed>
     */
    public function build(array $rules): array
    {
        $body = [];
        ksort($rules);

        foreach ($rules as $field => $fieldRules) {
            if ($this->has($fieldRules, 'prohibited') || str_contains($field, '$') || str_contains($field, '(')) {
                continue;
            }

            $isParent = false;
            foreach (array_keys($rules) as $other) {
                if (str_starts_with($other, $field.'.')) {
                    $isParent = true;
                    break;
                }
            }

            $value = $isParent ? null : $this->leaf($field, $fieldRules);
            $this->place($body, explode('.', $field), $value, $isParent);

            if ($this->has($fieldRules, 'confirmed') && ! str_contains($field, '.')) {
                $body[$field.'_confirmation'] = $value;
            }
        }

        return $body;
    }

    /** True when any value of the body is a file. */
    public function hasFile(mixed $body): bool
    {
        if ($body === self::FILE) {
            return true;
        }

        if (is_array($body)) {
            foreach ($body as $value) {
                if ($this->hasFile($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function place(array &$target, array $segments, mixed $value, bool $isParent): void
    {
        $segment = array_shift($segments);

        if ($segment === '*') {
            if ($segments === []) {
                if (! $isParent) {
                    $target = [$value];
                }

                return;
            }
            $target[0] ??= [];
            if (! is_array($target[0])) {
                $target[0] = [];
            }
            $this->place($target[0], $segments, $value, $isParent);

            return;
        }

        if ($segments === []) {
            if ($isParent) {
                $target[$segment] ??= [];
            } else {
                $target[$segment] = $value;
            }

            return;
        }

        if (! isset($target[$segment]) || ! is_array($target[$segment])) {
            $target[$segment] = [];
        }
        $this->place($target[$segment], $segments, $value, $isParent);
    }

    private function leaf(string $field, array $rules): mixed
    {
        $name = Str::afterLast($field, '.');
        $joined = strtolower(implode('|', $rules));

        // Optional and nullable: null keeps the example valid (an id of 1 may not exist).
        if ($this->has($rules, 'nullable') && ! $this->has($rules, 'required')) {
            return null;
        }

        foreach ($rules as $rule) {
            if (preg_match('/^(file|image|mimes:|mimetypes:)/i', $rule)) {
                return self::FILE;
            }
        }

        foreach ($rules as $rule) {
            if (preg_match('/^exists:([a-z0-9_.]+)/i', $rule, $m) || preg_match("/Rule::exists\\('([a-z0-9_.]+)'/i", $rule, $m)) {
                return '{{'.Str::singular(Str::afterLast($m[1], '.')).'}}';
            }
            if (preg_match('/^in:([^,]+)/', $rule, $m)) {
                return $this->scalar($m[1], $joined);
            }
            if (preg_match("/Rule::in\\(\\[\\s*'([^']+)'/", $rule, $m)) {
                return $m[1];
            }
        }

        if (preg_match('/(^|\|)(boolean|accepted|declined)/', $joined)) {
            return ! str_contains($joined, 'declined');
        }

        if (preg_match('/(^|\|)integer/', $joined)) {
            return max(1, $this->min($rules) ?? 1);
        }

        if (preg_match('/(^|\|)numeric|(^|\|)decimal/', $joined)) {
            return max(1000, $this->min($rules) ?? 0);
        }

        if (preg_match('/date_format:([^|]+)/', $joined, $m)) {
            return date(str_replace(['y', 'm', 'd', 'h', 'i', 's'], ['Y', 'm', 'd', 'H', 'i', 's'], $m[1]), mktime(10, 0, 0, 6, 30, 2027));
        }

        if (preg_match('/(^|\|)(date|after|before)/', $joined)) {
            return '2027-06-30';
        }

        if (str_contains($joined, 'email')) {
            return 'user@example.test';
        }

        if (preg_match('/(^|\|)array/', $joined)) {
            return [];
        }

        return $this->stringFor($name);
    }

    private function scalar(string $value, string $joined): mixed
    {
        return preg_match('/(^|\|)integer|(^|\|)numeric/', $joined) && is_numeric($value) ? $value + 0 : $value;
    }

    private function min(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (preg_match('/^(min|gte|gt):(\d+)/', $rule, $m)) {
                return (int) $m[2] + ($m[1] === 'gt' ? 1 : 0);
            }
        }

        return null;
    }

    private function stringFor(string $name): string
    {
        return match (true) {
            str_contains($name, 'password') => 'Password123!',
            (bool) preg_match('/phone|telp|whatsapp/', $name) => '081234567890',
            (bool) preg_match('/^(code|sku|barcode|document_number|account_number)$/', $name) => 'TEST-001',
            (bool) preg_match('/url|website/', $name) => 'https://example.test',
            (bool) preg_match('/color|colour/', $name) => '#1d4ed8',
            (bool) preg_match('/name|title|label/', $name) => 'Contoh '.Str::headline($name),
            default => 'contoh',
        };
    }

    private function has(array $rules, string $rule): bool
    {
        foreach ($rules as $candidate) {
            if ($candidate === $rule || str_starts_with($candidate, $rule.':')) {
                return true;
            }
        }

        return false;
    }
}
