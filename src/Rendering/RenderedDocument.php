<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Illuminate\Support\HtmlString;

final readonly class RenderedDocument
{
    public HtmlString $html;

    /**
     * @param  array{breakpoints: array{tablet: int, mobile: int}, tokens: array<string, array<string, string>>}  $design
     * @param  array<string, string>  $images
     */
    public function __construct(
        public string $markup,
        public string $css,
        public array $design,
        public array $images,
        ?string $styleNonce,
    ) {
        $nonce = $styleNonce === null ? '' : ' nonce="'.e($styleNonce).'"';
        $this->html = new HtmlString("<style{$nonce}>\n{$css}\n</style>\n{$markup}");
    }
}
