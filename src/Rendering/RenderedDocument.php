<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Illuminate\Support\HtmlString;

final readonly class RenderedDocument
{
    /** @param array<string, string> $images */
    public function __construct(
        public HtmlString $html,
        public array $images,
    ) {}
}
