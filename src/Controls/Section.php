<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Controls;

final readonly class Section
{
    /** @param list<Control> $controls */
    public function __construct(public string $label, public array $controls) {}
}
