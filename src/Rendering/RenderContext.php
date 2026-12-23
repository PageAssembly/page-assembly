<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

final readonly class RenderContext
{
    /** @param array<string, string> $imageUrls Already authorized by the host, keyed by asset UUID. */
    public function __construct(
        public array $imageUrls = [],
        public ?string $styleNonce = null,
    ) {}
}
