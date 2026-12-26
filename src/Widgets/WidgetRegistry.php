<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Widgets;

use InvalidArgumentException;
use LogicException;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use PageAssembly\PageAssembly\Documents\InvalidDocument;

final class WidgetRegistry
{
    /** @var array<string, array<int, WidgetDefinition>> */
    private array $definitions = [];

    /** @var array<string, array<int, bool>> */
    private array $available = [];

    private bool $sealed = false;

    public function __construct()
    {
        foreach (BuiltInWidgets::definitions() as $widget) {
            $this->definitions[$widget->id][$widget->version] = $widget;
        }
    }

    public static function validId(string $id): bool
    {
        return strlen($id) <= 64 && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*:[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $id) === 1;
    }

    public function register(WidgetDefinition $widget): void
    {
        if ($this->sealed) {
            throw new LogicException('Register widgets during service provider boot.');
        }
        if (! self::validId($widget->id)) {
            throw new InvalidArgumentException("Invalid widget identifier: {$widget->id}.");
        }
        $namespace = explode(':', $widget->id, 2)[0];
        if (in_array($namespace, ['pageassembly', 'pageassembly-pro'], true)) {
            throw new InvalidArgumentException("Reserved widget namespace: {$namespace}.");
        }
        if (! self::validVersion($widget->version)) {
            throw new InvalidArgumentException("Invalid widget version: {$widget->id}@{$widget->version}.");
        }
        if (isset($this->definitions[$widget->id][$widget->version])) {
            throw new InvalidArgumentException("Duplicate widget: {$widget->id}@{$widget->version}.");
        }

        $schema = new DocumentSchema(registry: $this);
        WidgetRegistration::validate($widget, $schema);
        try {
            $schema->validateWidgetDefaults($widget);
        } catch (InvalidDocument $error) {
            throw new InvalidArgumentException("Invalid widget defaults: {$widget->id}. {$error->getMessage()}", previous: $error);
        }

        $this->definitions[$widget->id][$widget->version] = $widget;
        $this->available = [];
    }

    public function seal(): void
    {
        $this->sealed = true;
    }

    public static function validVersion(int $version): bool
    {
        return $version >= 1 && $version <= 2147483647;
    }

    public function resolve(string $id, int $version): ?WidgetDefinition
    {
        return $this->failure($id, $version) === null ? $this->definitions[$id][$version] : null;
    }

    public function failure(string $id, int $version): ?string
    {
        if (! isset($this->definitions[$id])) {
            return 'unsupported_widget';
        }
        if (! isset($this->definitions[$id][$version])) {
            return 'unsupported_widget_version';
        }

        return $this->dependenciesAvailable($id, $version, []) ? null : 'unresolved_widget_dependencies';
    }

    /** @param array<string, true> $visiting */
    private function dependenciesAvailable(string $id, int $version, array $visiting): bool
    {
        $key = "{$id}@{$version}";
        $widget = $this->definitions[$id][$version] ?? null;
        if ($widget === null || isset($visiting[$key])) {
            return false;
        }
        if (isset($this->available[$id][$version])) {
            return $this->available[$id][$version];
        }

        $visiting[$key] = true;
        foreach ($widget->dependencies as $dependency => $requiredVersion) {
            if (! $this->dependenciesAvailable($dependency, $requiredVersion, $visiting)) {
                return $this->available[$id][$version] = false;
            }
        }

        return $this->available[$id][$version] = true;
    }

    /** @return array<string, array<int, WidgetDefinition>> */
    public function definitions(): array
    {
        $definitions = $this->definitions;
        ksort($definitions, SORT_STRING);
        foreach ($definitions as &$versions) {
            ksort($versions, SORT_NUMERIC);
        }

        return $definitions;
    }

    /** @return list<array<string, mixed>> */
    public function editorMetadata(): array
    {
        $metadata = [];
        foreach ($this->definitions() as $versions) {
            foreach ($versions as $widget) {
                if ($this->failure($widget->id, $widget->version) !== null) {
                    continue;
                }
                $dependencies = $widget->dependencies;
                ksort($dependencies, SORT_STRING);
                $metadata[] = [
                    'id' => $widget->id,
                    'version' => $widget->version,
                    'label' => $widget->label,
                    'category' => $widget->category,
                    'paletteOrder' => $widget->paletteOrder,
                    'icon' => $widget->icon,
                    'children' => $widget->acceptsChildren,
                    'controls' => $widget->controls,
                    'props' => $widget->props,
                    'defaults' => (object) $widget->defaults,
                    'insertion' => (object) $widget->insertion,
                    'dependencies' => (object) $dependencies,
                    'canvas' => $widget->canvas,
                ];
            }
        }

        return $metadata;
    }
}
