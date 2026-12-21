<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Controls;

final readonly class Control
{
    /**
     * @param  array<int|string, string>|null  $labels
     * @param  array<string, bool>|null  $when
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $type,
        public ?array $labels = null,
        public ?array $when = null,
        public ?string $tokens = null,
        public bool $inline = false,
    ) {}
}
