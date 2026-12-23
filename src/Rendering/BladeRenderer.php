<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\HtmlString;
use PageAssembly\PageAssembly\Documents\CanonicalDocument;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use PageAssembly\PageAssembly\Styles\StyleCompiler;
use PageAssembly\PageAssembly\Styles\StyleDefaults;

/** @internal Used to project an already selected snapshot. */
final readonly class BladeRenderer
{
    public function __construct(
        private Factory $views,
        private DocumentSchema $schema,
        private StyleCompiler $styles,
        private RichTextRenderer $richText,
    ) {}

    public function render(CanonicalDocument $document, RenderContext $context = new RenderContext): RenderedDocument
    {
        $tree = $this->schema->normalize($document);
        $assets = new AssetDependencies($context, $this->schema);
        $html = $this->views->make('pageassembly::render.document', [
            'document' => $tree,
            'css' => $this->styles->compile($tree, StyleDefaults::configured($this->schema)),
            'nonce' => $context->styleNonce,
            'assets' => $assets,
            'richText' => $this->richText,
        ])->render();

        return new RenderedDocument(new HtmlString($html), $assets->images());
    }
}
