<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use JsonException;
use PageAssembly\PageAssembly\Widgets\WidgetDefinition;
use PageAssembly\PageAssembly\Widgets\WidgetRegistry;
use stdClass;

final class DocumentSchema
{
    public const int VERSION = 2;

    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS;

    /** @var array<string, mixed> */
    private readonly array $schema;

    public function __construct(
        private readonly int $version = self::VERSION,
        private readonly WidgetRegistry $registry = new WidgetRegistry,
    ) {
        $path = dirname(__DIR__, 2).'/resources/document/v'.$this->version.'.schema.json';
        $this->schema = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{bytes: positive-int, nodes: positive-int, depth: positive-int, jsonDepth: positive-int} */
    public function limits(): array
    {
        return $this->schema['x-pageassembly']['limits'];
    }

    public function decode(string $json): CanonicalDocument
    {
        $draft = $this->parse($json);
        if ($this->version === self::VERSION && $draft instanceof stdClass && in_array($draft->schema_version ?? null, [1, 1.0], true)) {
            return $this->normalize((new SchemaMigrator)->upgrade($this->normalizeNumbers((new self(1))->parse($json))));
        }

        return $this->normalizeParsed($draft);
    }

    public function parse(string $json): mixed
    {
        if (strlen($json) > $this->limits()['bytes']) {
            throw new InvalidDocument('/', 'payload_limit');
        }

        try {
            return json_decode($json, depth: $this->limits()['jsonDepth'], flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidDocument('/', $error->getCode() === JSON_ERROR_DEPTH ? 'json_depth' : 'invalid_json');
        }
    }

    public function normalize(mixed $draft): CanonicalDocument
    {
        // A JSON round-trip detaches caller state and applies the same wire bounds to PHP callers.
        return $this->decode($this->encode($draft));
    }

    private function normalizeParsed(mixed $draft): CanonicalDocument
    {
        $draft = $this->normalizeNumbers($draft);
        if (! $draft instanceof stdClass) {
            throw new InvalidDocument('/', 'type');
        }

        $this->validate($draft, $this->schema, '');
        $this->checkBreakpoints($draft->settings);
        $ids = [];
        $this->normalizeNodes($draft->elements, '/elements', 1, $ids);
        $this->encode($draft);

        return new CanonicalDocument($draft->document_id, $draft->settings, $draft->elements, $this->version);
    }

    public function validateStyleSettings(stdClass $settings): void
    {
        $this->validate($settings, $this->schema['properties']['settings'], '/settings');
        $this->checkBreakpoints($settings);
    }

    /** @param list<stdClass> $nodes Normalized canonical nodes. */
    public function assertPublishable(array $nodes, string $path = '/elements'): void
    {
        foreach ($nodes as $index => $node) {
            $at = "{$path}/{$index}";
            $failure = $this->registry->failure($node->type, $node->widget_version);
            if ($failure !== null) {
                $field = $failure === 'unsupported_widget_version' ? 'widget_version' : 'type';
                throw new InvalidDocument("{$at}/{$field}", $failure);
            }
            $this->assertPublishable($node->children, "{$at}/children");
        }
    }

    /** @internal Check a widget control's binding against the canonical style vocabulary. */
    public function hasStyleDeclaration(string $key): bool
    {
        return isset($this->schema['$defs']['declarations']['properties'][$key]);
    }

    /** @internal Validate registration defaults through the canonical rules. */
    public function validateWidgetDefaults(WidgetDefinition $widget): void
    {
        $props = $this->parse($this->encode((object) $widget->defaults));
        $insertion = $this->parse($this->encode((object) array_replace($widget->defaults, $widget->insertion)));
        $this->validate($this->normalizeNumbers($props), $widget->props, '/defaults');
        $this->validate($this->normalizeNumbers($insertion), $widget->props, '/insertion');
    }

    public function isSafeUrl(string $url): bool
    {
        try {
            $this->validate($url, $this->schema['$defs']['safeUrl'], '');
        } catch (InvalidDocument) {
            return false;
        }

        return true;
    }

    private function checkBreakpoints(stdClass $settings): void
    {
        $breakpoints = $settings->breakpoints ?? null;
        if ($breakpoints !== null && $breakpoints->mobile >= $breakpoints->tablet) {
            throw new InvalidDocument('/settings/breakpoints/mobile', 'range');
        }
    }

    public function encode(mixed $draft): string
    {
        // Use shortest round-trip representations independently of the host's PHP settings.
        $precision = ini_set('serialize_precision', '-1');
        try {
            $json = json_encode($draft, self::JSON_FLAGS, $this->limits()['jsonDepth']);
        } catch (JsonException $error) {
            throw new InvalidDocument('/', $error->getCode() === JSON_ERROR_DEPTH ? 'json_depth' : 'invalid_json');
        } finally {
            if ($precision !== false) {
                ini_set('serialize_precision', $precision);
            }
        }

        // PHP uses scientific notation below 1e-4. Match JSON.stringify's spelling
        // so the compact byte limit is identical, and leave all string tokens alone.
        $json = preg_replace_callback(
            <<<'REGEX'
                ~"(?:[^"\\]++|(?:\\.)++)*+"(*SKIP)(*F)|(-?)([0-9])(?:\.([0-9]+))?e-([0-9]+)|-0(?=[,}\]]|\z)~
                REGEX,
            static function (array $match): string {
                if ($match[0] === '-0') {
                    return '0';
                }

                [, $sign, $digit, $fraction, $exponent] = $match;
                $fraction = rtrim($fraction, '0');
                if ((int) $exponent <= 6) {
                    return $sign.'0.'.str_repeat('0', (int) $exponent - 1).$digit.$fraction;
                }

                return $sign.$digit.($fraction === '' ? '' : '.'.$fraction).'e-'.$exponent;
            },
            $json,
        ) ?? throw new InvalidDocument('/', 'invalid_json');
        if (strlen($json) > $this->limits()['bytes']) {
            throw new InvalidDocument('/', 'payload_limit');
        }

        return $json;
    }

    private function normalizeNumbers(mixed $value): mixed
    {
        if (is_float($value) && ! is_finite($value)) {
            throw new InvalidDocument('/', 'invalid_json');
        }
        if (is_int($value) || is_float($value)) {
            if (abs($value) > 9007199254740991) {
                throw new InvalidDocument('/', 'number_range');
            }
            if (is_float($value) && floor($value) === $value) {
                return (int) $value;
            }
        }

        if ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $key => $child) {
                $value->{$key} = $this->normalizeNumbers($child);
            }
        }
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $value[$key] = $this->normalizeNumbers($child);
            }
        }

        return $value;
    }

    /** @param array<string, true> $ids */
    private function normalizeNodes(mixed $nodes, string $path, int $depth, array &$ids): void
    {
        $limits = $this->limits();
        foreach ($nodes as $index => $node) {
            $at = "{$path}/{$index}";
            if ($depth > $limits['depth']) {
                throw new InvalidDocument($at, 'depth_limit');
            }
            $id = $node->id;
            if (! is_string($id)) {
                throw new InvalidDocument("{$at}/id", 'type');
            }
            if (isset($ids[$id])) {
                throw new InvalidDocument("{$at}/id", 'duplicate_id');
            }
            if (count($ids) >= $limits['nodes']) {
                throw new InvalidDocument($at, 'node_limit');
            }
            $ids[$id] = true;

            $contract = $this->widgetRules($node->type, $node->widget_version);
            if ($contract !== null) {
                if (! $contract['children'] && $node->children !== []) {
                    throw new InvalidDocument("{$at}/children", 'invalid_nesting');
                }
                foreach ($contract['defaults'] as $key => $default) {
                    if (! property_exists($node->props, $key)) {
                        $value = is_scalar($default) || $default === null ? $default : $this->parse($this->encode($default));
                        $node->props->{$key} = $this->normalizeNumbers($value);
                    }
                }
                $this->validate($node->props, $contract['props'], "{$at}/props");
                if ($this->version === self::VERSION && $node->type === 'pageassembly:text' && $node->widget_version === 1 && isset($node->props->rich_text)) {
                    $count = $text = 0;
                    $this->validateRichText($node->props->rich_text, "{$at}/props/rich_text", 1, $count, $text);
                }
            }

            $this->normalizeNodes($node->children, "{$at}/children", $depth + 1, $ids);
        }
    }

    /** @return array{children: bool, defaults: array<string, mixed>, props: array<string, mixed>}|null */
    private function widgetRules(string $type, int $version): ?array
    {
        if ($this->version === 1) {
            return $this->schema['x-pageassembly']['widgets'][$type][$version] ?? null;
        }
        $widget = $this->registry->resolve($type, $version);

        return $widget === null ? null : [
            'children' => $widget->acceptsChildren,
            'defaults' => $widget->defaults,
            'props' => $widget->props,
        ];
    }

    private function validateRichText(stdClass $node, string $path, int $depth, int &$count, int &$text): void
    {
        $spec = $this->schema['x-pageassembly']['richText'];
        if ($depth > $spec['maxDepth']) {
            throw new InvalidDocument($path, 'depth_limit');
        }
        if (++$count > $spec['maxNodes']) {
            throw new InvalidDocument($path, 'node_limit');
        }
        $rule = $spec['nodes'][$node->type] ?? throw new InvalidDocument("{$path}/type", 'option');
        $this->validate($node->attrs ?? new stdClass, [
            'type' => 'object',
            'properties' => $rule['attrs'] ?? [],
            'required' => $rule['requiredAttrs'] ?? [],
            'additionalProperties' => false,
        ], "{$path}/attrs");

        if ($node->type === 'text') {
            if (! isset($node->text) || $node->text === '') {
                throw new InvalidDocument("{$path}/text", 'length');
            }
            $text += mb_strlen($node->text, 'UTF-8');
            if ($text > $spec['maxText']) {
                throw new InvalidDocument("{$path}/text", 'length');
            }
        } elseif (isset($node->text)) {
            throw new InvalidDocument("{$path}/text", 'unknown_field');
        }
        $marks = $node->marks ?? [];
        if (isset($node->marks) && ! ($rule['inline'] ?? false)) {
            throw new InvalidDocument("{$path}/marks", 'unknown_field');
        }
        $seen = [];
        foreach ($marks as $index => $mark) {
            $at = "{$path}/marks/{$index}";
            $attrs = $spec['marks'][$mark->type] ?? throw new InvalidDocument("{$at}/type", 'option');
            if (isset($seen[$mark->type]) || ($mark->type === 'code' && count($marks) > 1)) {
                throw new InvalidDocument("{$at}/type", 'option');
            }
            $seen[$mark->type] = true;
            $this->validate($mark->attrs ?? new stdClass, [
                'type' => 'object',
                'properties' => $attrs,
                'required' => array_keys($attrs),
                'additionalProperties' => false,
            ], "{$at}/attrs");
        }

        $children = $node->content ?? [];
        if (count($children) < ($rule['minChildren'] ?? 0)
            || (isset($rule['first']) && $children[0]->type !== $rule['first'])
            || (isset($node->content) && ! isset($rule['children']))) {
            throw new InvalidDocument("{$path}/content", 'invalid_nesting');
        }
        foreach ($children as $index => $child) {
            $at = "{$path}/content/{$index}";
            if (! in_array($child->type, $rule['children'], true) || (($rule['plain'] ?? false) && ! empty($child->marks))) {
                throw new InvalidDocument($at, 'invalid_nesting');
            }
            $this->validateRichText($child, $at, $depth + 1, $count, $text);
        }
    }

    /** @param array<string, mixed> $rule */
    private function validate(mixed $value, array $rule, string $path): void
    {
        if (isset($rule['$ref'])) {
            $this->validate($value, $this->schema['$defs'][substr($rule['$ref'], 8)], $path);

            return;
        }

        $reason = match (true) {
            isset($rule['const']) && $rule['const'] !== $value => 'unsupported_version',
            isset($rule['enum']) && ! in_array($value, $rule['enum'], true) => 'option',
            ($rule['type'] ?? null) === 'object' && ! $value instanceof stdClass => 'type',
            ($rule['type'] ?? null) === 'array' && ! is_array($value) => 'type',
            ($rule['type'] ?? null) === 'integer' && ! is_int($value) => 'type',
            ($rule['type'] ?? null) === 'boolean' && ! is_bool($value) => 'type',
            $value instanceof stdClass && isset($rule['maxProperties']) && count(get_object_vars($value)) > $rule['maxProperties'] => 'length',
            ($rule['type'] ?? null) === 'string' && ! is_string($value) => 'type',
            is_array($value) && isset($rule['maxItems']) && count($value) > $rule['maxItems'] => 'node_limit',
            is_int($value) && isset($rule['minimum']) && ($value < $rule['minimum'] || $value > $rule['maximum']) => 'range',
            is_string($value) && isset($rule['maxLength']) && mb_strlen($value, 'UTF-8') > $rule['maxLength'] => 'length',
            is_string($value) && isset($rule['pattern']) && preg_match('~'.$rule['pattern'].'~D', $value) !== 1 => 'format',
            default => null,
        };

        if ($reason !== null) {
            throw new InvalidDocument($path === '' ? '/' : $path, $reason);
        }

        if ($value instanceof stdClass) {
            foreach ($rule['required'] ?? [] as $field) {
                if (! property_exists($value, $field)) {
                    throw new InvalidDocument("{$path}/{$field}", 'required');
                }
            }
            foreach (get_object_vars($value) as $field => $property) {
                $pointer = $path.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $field);
                if (isset($rule['propertyNames'])) {
                    $this->validate((string) $field, $rule['propertyNames'], $pointer);
                }
                $child = $rule['properties'][$field] ?? $rule['additionalProperties'] ?? true;
                if ($child === false) {
                    throw new InvalidDocument($pointer, 'unknown_field');
                }
                if (is_array($child)) {
                    $this->validate($property, $child, $pointer);
                }
            }
        } elseif (is_array($value) && isset($rule['items'])) {
            foreach ($value as $index => $item) {
                $this->validate($item, $rule['items'], "{$path}/{$index}");
            }
        }
    }
}
