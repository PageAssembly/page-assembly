<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Widgets;

use InvalidArgumentException;
use JsonException;
use PageAssembly\PageAssembly\Controls\Control;
use PageAssembly\PageAssembly\Controls\Section;
use PageAssembly\PageAssembly\Controls\Tab;
use PageAssembly\PageAssembly\Documents\DocumentSchema;

/** @internal Validates the declarations accepted from external providers. */
final class WidgetRegistration
{
    public static function validate(WidgetDefinition $widget, DocumentSchema $schema): void
    {
        try {
            json_encode([$widget->label, $widget->props, $widget->controls], JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException("Invalid widget metadata: {$widget->id}.", previous: $error);
        }
        $valid = trim($widget->label) !== ''
            && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $widget->category) === 1
            && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $widget->icon) === 1
            && $widget->paletteOrder >= 0 && $widget->paletteOrder <= 2147483647
            && $widget->canvas === null
            && $widget->bladeView !== null
            && preg_match('/^(?:[a-zA-Z0-9_-]+::)?[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/D', $widget->bladeView) === 1
            && ($widget->props['type'] ?? null) === 'object'
            && self::validRule($widget->props);

        if (! $valid) {
            throw new InvalidArgumentException("Invalid widget definition: {$widget->id}.");
        }
        if (! self::validDependencies($widget->dependencies)) {
            throw new InvalidArgumentException("Invalid widget dependency: {$widget->id}.");
        }
        if (! self::validList($widget->controls, static fn (mixed $tab): bool => self::validTab($tab, $widget, $schema))) {
            throw new InvalidArgumentException("Invalid widget controls: {$widget->id}.");
        }
    }

    /** @param array<array-key, mixed> $dependencies */
    private static function validDependencies(array $dependencies): bool
    {
        foreach ($dependencies as $id => $version) {
            if (! is_string($id) || ! WidgetRegistry::validId($id) || ! is_int($version) || ! WidgetRegistry::validVersion($version)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @param  callable(mixed): bool  $check
     */
    private static function validList(array $items, callable $check): bool
    {
        return array_is_list($items) && array_all($items, $check);
    }

    private static function validTab(mixed $tab, WidgetDefinition $widget, DocumentSchema $schema): bool
    {
        if (! $tab instanceof Tab || trim($tab->label) === '' || ! in_array($tab->binding, ['props', 'styles'], true)) {
            return false;
        }

        return self::validList($tab->sections, static function (mixed $section) use ($tab, $widget, $schema): bool {
            return $section instanceof Section && trim($section->label) !== ''
                && self::validList($section->controls, static fn (mixed $control): bool => self::validControl($control, $tab, $widget, $schema));
        });
    }

    private static function validControl(mixed $control, Tab $tab, WidgetDefinition $widget, DocumentSchema $schema): bool
    {
        if (! $control instanceof Control || trim($control->label) === '' || $control->inline
            || ! in_array($control->type, ['text', 'textarea', 'number', 'select', 'toggle', 'color', 'url', 'media', 'repeater', 'dimension'], true)
            || ! in_array($control->tokens, [null, 'colors', 'fonts'], true)) {
            return false;
        }
        foreach (array_keys($control->when ?? []) as $key) {
            if (($widget->props['properties'][$key]['type'] ?? null) !== 'boolean') {
                return false;
            }
        }

        return $tab->binding === 'props'
            ? isset($widget->props['properties'][$control->key])
            : $schema->hasStyleDeclaration($control->key);
    }

    /** @param array<string, mixed> $rule */
    private static function validRule(array $rule): bool
    {
        if (isset($rule['$ref'])) {
            return count($rule) === 1 && in_array($rule['$ref'], ['#/$defs/uuid', '#/$defs/safeUrl'], true);
        }
        $type = $rule['type'] ?? null;
        $keywords = match ($type) {
            'object' => ['properties', 'required', 'additionalProperties'],
            'array' => ['items', 'maxItems'],
            'string' => ['maxLength', 'enum'],
            'integer' => ['minimum', 'maximum', 'enum'],
            'boolean' => [],
            default => null,
        };
        if ($keywords === null || array_diff(array_keys($rule), ['type', ...$keywords]) !== []) {
            return false;
        }
        if (array_key_exists('enum', $rule)) {
            $options = $rule['enum'];
            if (! is_array($options) || ! array_is_list($options) || $options === []) {
                return false;
            }
            foreach ($options as $option) {
                if ($type === 'string' ? ! is_string($option) : ! is_int($option) || abs($option) > 9007199254740991) {
                    return false;
                }
            }
        }

        return match ($type) {
            'object' => self::validObject($rule),
            'array' => is_int($rule['maxItems'] ?? null) && $rule['maxItems'] >= 0
                && is_array($rule['items'] ?? null) && self::validRule($rule['items']),
            'string' => is_int($rule['maxLength'] ?? null) && $rule['maxLength'] >= 0,
            'integer' => is_int($rule['minimum'] ?? null) && is_int($rule['maximum'] ?? null)
                && $rule['minimum'] >= -9007199254740991 && $rule['maximum'] <= 9007199254740991
                && $rule['minimum'] <= $rule['maximum'],
            default => true,
        };
    }

    /** @param array<string, mixed> $rule */
    private static function validObject(array $rule): bool
    {
        $properties = $rule['properties'] ?? [];
        $required = $rule['required'] ?? [];
        if (($rule['additionalProperties'] ?? null) !== false || ! is_array($properties)
            || ! is_array($required) || ! array_is_list($required)) {
            return false;
        }
        foreach ($properties as $key => $child) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]*$/D', $key) !== 1
                || ! is_array($child) || ! self::validRule($child)) {
                return false;
            }
        }
        foreach ($required as $key) {
            if (! is_string($key) || ! isset($properties[$key])) {
                return false;
            }
        }

        return true;
    }
}
