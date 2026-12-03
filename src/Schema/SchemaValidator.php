<?php
namespace WackyStudio\Flatblog\Schema;

/**
 * Validates parsed YAML against the JSON Schema subset SiteSchema uses: type,
 * properties, required, items, enum, minimum, maximum, not and anyOf. Other
 * keywords are ignored. No dependency, because none may be added for this.
 *
 * PHP has no separate object type: an array with string keys is an object, a
 * list is an array, and an empty array is both.
 */
final class SchemaValidator
{
    /**
     * @return array[] Each `path` (string[] of keys), `keyword` and `message`. Empty when valid.
     */
    public function validate(array $schema, $data, array $path = []): array
    {
        $violations = [];

        if (isset($schema['type']) && !$this->hasType($data, (array) $schema['type'])) {
            return [$this->violation($path, 'type', 'must be ' . implode(' or ', (array) $schema['type']) . ', not ' . $this->typeOf($data))];
        }

        if (isset($schema['enum']) && !in_array($data, $schema['enum'], true)) {
            $violations[] = $this->violation($path, 'enum', 'must be one of ' . implode(', ', array_map('json_encode', $schema['enum'])));
        }

        if (isset($schema['not']) && $this->validate($schema['not'], $data, $path) === []) {
            $violations[] = $this->violation($path, 'not', isset($schema['not']['type']) && $schema['not']['type'] === 'null' ? 'must not be empty' : 'has a value that is not allowed');
        }

        if (isset($schema['anyOf'])) {
            $matched = false;
            foreach ($schema['anyOf'] as $option) {
                if ($this->validate($option, $data, $path) === []) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $violations[] = $this->violation($path, 'anyOf', 'has a value of a form that is not allowed');
            }
        }

        if (is_int($data) || is_float($data)) {
            if (isset($schema['minimum']) && $data < $schema['minimum']) {
                $violations[] = $this->violation($path, 'minimum', "must be at least {$schema['minimum']}");
            }
            if (isset($schema['maximum']) && $data > $schema['maximum']) {
                $violations[] = $this->violation($path, 'maximum', "must be at most {$schema['maximum']}");
            }
        }

        if (is_array($data) && !array_is_list($data) || $data === []) {
            foreach ($schema['required'] ?? [] as $key) {
                if (!is_array($data) || !array_key_exists($key, $data)) {
                    $violations[] = $this->violation(array_merge($path, [$key]), 'required', 'is required');
                }
            }

            foreach ($schema['properties'] ?? [] as $key => $property) {
                if (is_array($data) && array_key_exists($key, $data)) {
                    $violations = array_merge($violations, $this->validate($property, $data[$key], array_merge($path, [(string) $key])));
                }
            }
        }

        if (is_array($data) && array_is_list($data) && isset($schema['items'])) {
            foreach ($data as $index => $item) {
                $violations = array_merge($violations, $this->validate($schema['items'], $item, array_merge($path, [(string) $index])));
            }
        }

        return $violations;
    }

    private function hasType($data, array $types): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $data === null,
                'boolean' => is_bool($data),
                'integer' => is_int($data),
                'number' => is_int($data) || is_float($data),
                'string' => is_string($data),
                'array' => is_array($data) && array_is_list($data),
                'object' => is_array($data) && (!array_is_list($data) || $data === []),
                default => false,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function typeOf($data): string
    {
        return match (true) {
            $data === null => 'empty (null)',
            is_bool($data) => 'boolean',
            is_int($data) => 'integer',
            is_float($data) => 'number',
            is_string($data) => 'string',
            is_array($data) && array_is_list($data) => 'a list',
            default => 'a mapping',
        };
    }

    private function violation(array $path, string $keyword, string $message): array
    {
        return ['path' => $path, 'keyword' => $keyword, 'message' => ($path === [] ? 'the file' : implode('.', $path)) . ' ' . $message];
    }
}
