<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Widgets;

use PageAssembly\PageAssembly\Controls\Tab;

/** A trusted package's definition of one exact widget schema version. */
final readonly class WidgetDefinition
{
    /**
     * @param  array<string, mixed>  $props  Canonical object rule
     * @param  array<string, mixed>  $defaults  Defaults applied to missing props
     * @param  list<Tab>  $controls
     * @param  array<string, int>  $dependencies  Widget IDs and exact schema versions
     * @param  array<string, mixed>  $insertion  Overrides applied when inserting a new node
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $label,
        public string $category,
        public string $icon,
        public bool $acceptsChildren,
        public array $props,
        public array $defaults,
        public array $controls,
        public ?string $bladeView,
        public array $dependencies = [],
        public ?string $canvas = null,
        public array $insertion = [],
        public int $paletteOrder = 100,
    ) {}
}
