<?php

namespace App\Support\ApiDocs;

use stdClass;

/**
 * JSON Schema (OpenAPI 3.1) from validation rules as written in the code. Rules without a JSON Schema
 * equivalent (exists, unique, closures, ...) are listed in the property's description.
 */
class RuleSchema
{
    /** Rules fully expressed by the schema itself. */
    private const EXPRESSED = ['required', 'nullable', 'string', 'integer', 'numeric', 'boolean', 'array', 'email', 'date', 'file', 'image', 'sometimes', 'bail'];

    /** @param array<string, list<string>> $rules */
    public function build(array $rules): array
    {
        $tree = [];
        foreach ($rules as $field => $fieldRules) {
            $node = &$tree;
            foreach (explode('.', (string) $field) as $segment) {
                $node['children'][$segment] ??= [];
                $node = &$node['children'][$segment];
            }
            $node['rules'] = $fieldRules;
            unset($node);

            if ($this->has($fieldRules, 'confirmed')) {
                $tree['children'][$field.'_confirmation']['rules'] = array_values(array_diff($fieldRules, ['confirmed']));
            }
        }

        return $this->object($tree['children'] ?? []);
    }

    /** Schema of a curated example value. */
    public function fromExample(mixed $value): array
    {
        return match (true) {
            is_bool($value) => ['type' => 'boolean'],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            is_array($value) && array_is_list($value) => ['type' => 'array', 'items' => $value === [] ? new stdClass : $this->fromExample($value[0])],
            is_array($value) => ['type' => 'object', 'properties' => (object) array_map($this->fromExample(...), $value)],
            is_string($value) => ['type' => 'string'],
            default => ['description' => 'Opsional, boleh null.'],
        };
    }

    private function object(array $children): array
    {
        $properties = [];
        $required = [];
        foreach ($children as $name => $node) {
            $properties[$name] = $this->property($node);
            // Rules merged from two branches (create/update) hold both "required" and "nullable": optional.
            if ($this->has($node['rules'] ?? [], 'required') && ! $this->has($node['rules'], 'nullable') && ! $this->has($node['rules'], 'sometimes')) {
                $required[] = (string) $name;
            }
        }

        $schema = ['type' => 'object', 'properties' => (object) $properties];
        if ($required) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    private function property(array $node): array
    {
        $rules = $node['rules'] ?? [];
        $children = $node['children'] ?? [];

        if (isset($children['*'])) {
            $schema = ['type' => 'array', 'items' => $this->property($children['*'])];
        } elseif ($children) {
            $schema = $this->object($children);
        } else {
            $schema = $this->leaf($rules);
        }

        $notes = [];
        foreach ($rules as $rule) {
            [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);

            if ($argument !== null && is_numeric($argument) && in_array($name, ['min', 'max', 'gt', 'gte', 'lt', 'lte', 'size'], true)) {
                $this->limit($schema, $name, $argument + 0);
            } elseif ($name === 'between' && preg_match('/^(-?[\d.]+),(-?[\d.]+)$/', (string) $argument, $m)) {
                $this->limit($schema, 'min', $m[1] + 0);
                $this->limit($schema, 'max', $m[2] + 0);
            } elseif ($name === 'in' && $argument !== null) {
                $values = array_map(fn ($v) => trim($v, '"'), explode(',', $argument));
                $numeric = in_array($schema['type'] ?? null, ['integer', 'number'], true);
                $schema['enum'] = $numeric ? array_map(fn ($v) => $v + 0, $values) : $values;
            } elseif (! in_array($name, self::EXPRESSED, true) || $argument !== null) {
                $notes[] = "`{$rule}`";
            }
        }

        if ($this->has($rules, 'nullable') && isset($schema['type'])) {
            $schema['type'] = [$schema['type'], 'null'];
            if (isset($schema['enum'])) {
                $schema['enum'][] = null;
            }
        }
        if ($notes) {
            $schema['description'] = 'Aturan lain: '.implode(', ', $notes);
        }

        return $schema;
    }

    private function leaf(array $rules): array
    {
        return match (true) {
            $this->has($rules, 'image'), $this->has($rules, 'file'), $this->has($rules, 'mimes'), $this->has($rules, 'mimetypes') => ['type' => 'string', 'format' => 'binary'],
            $this->has($rules, 'boolean') => ['type' => 'boolean'],
            $this->has($rules, 'integer') => ['type' => 'integer'],
            $this->has($rules, 'numeric'), $this->has($rules, 'decimal') => ['type' => 'number'],
            $this->has($rules, 'array') => ['type' => 'array', 'items' => new stdClass],
            $this->has($rules, 'email') => ['type' => 'string', 'format' => 'email'],
            $this->has($rules, 'date') => ['type' => 'string', 'description' => 'Tanggal, mis. 2027-06-30'],
            $this->has($rules, 'exists') && ! $this->has($rules, 'string') && $this->existsById($rules) => ['type' => 'integer'],
            default => ['type' => 'string'],
        };
    }

    private function limit(array &$schema, string $rule, int|float $value): void
    {
        $type = $schema['type'] ?? null;
        if (($schema['format'] ?? null) === 'binary') {
            return; // kilobytes, not characters
        }

        $keys = match ($type) {
            'integer', 'number' => ['min' => ['minimum'], 'gte' => ['minimum'], 'gt' => ['exclusiveMinimum'], 'max' => ['maximum'], 'lte' => ['maximum'], 'lt' => ['exclusiveMaximum'], 'size' => ['minimum', 'maximum']],
            'array' => ['min' => ['minItems'], 'max' => ['maxItems'], 'size' => ['minItems', 'maxItems']],
            'string' => ['min' => ['minLength'], 'max' => ['maxLength'], 'size' => ['minLength', 'maxLength']],
            default => [],
        };
        foreach ($keys[$rule] ?? [] as $key) {
            $schema[$key] = $value;
        }
    }

    private function existsById(array $rules): bool
    {
        foreach ($rules as $rule) {
            if (preg_match('/^exists:[^,]+(,id)?$/', $rule)) {
                return true;
            }
        }

        return false;
    }

    private function has(array $rules, string $name): bool
    {
        foreach ($rules as $rule) {
            if ($rule === $name || str_starts_with($rule, $name.':')) {
                return true;
            }
        }

        return false;
    }
}
