<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use PageAssembly\PageAssembly\Documents\DocumentSchema;

/** @internal */
final class AssetDependencies
{
    /** @var array<string, string> */
    private array $images = [];

    public function __construct(
        private readonly RenderContext $context,
        private readonly DocumentSchema $schema,
    ) {}

    public function image(?string $assetId): ?string
    {
        $url = $assetId === null ? null : ($this->context->imageUrls[$assetId] ?? null);
        if ($url === null || str_starts_with($url, '#') || ! $this->schema->isSafeUrl($url)) {
            return null;
        }

        return $this->images[$assetId] = $url;
    }

    /** @return array<string, string> */
    public function images(): array
    {
        return $this->images;
    }
}
