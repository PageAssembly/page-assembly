<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Controls;

final readonly class Tab
{
    /** @param list<Section> $sections */
    public function __construct(public string $label, public string $binding, public array $sections) {}
}
