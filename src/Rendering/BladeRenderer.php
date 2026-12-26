<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Illuminate\Contracts\View\Factory;
use LogicException;
use PageAssembly\PageAssembly\Documents\CanonicalDocument;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use PageAssembly\PageAssembly\Styles\StyleCompiler;
use PageAssembly\PageAssembly\Styles\StyleDefaults;
use PageAssembly\PageAssembly\Widgets\WidgetRegistry;

/** @internal Used to project an already selected snapshot. */
final readonly class BladeRenderer
{
    public const int VERSION = 3;

    public function __construct(
        private Factory $views,
        private DocumentSchema $schema,
        private StyleCompiler $styles,
        private RichTextRenderer $richText,
        private WidgetRegistry $widgets,
    ) {}

    public function render(CanonicalDocument $document, RenderContext $context = new RenderContext): RenderedDocument
    {
        $tree = $this->schema->normalize($document);
        $assets = new AssetDependencies($context, $this->schema);
        $defaults = StyleDefaults::configured($this->schema);
        $baseCss = file_get_contents(dirname(__DIR__, 2).'/resources/document/render.css');
        if ($baseCss === false) {
            throw new LogicException('The PageAssembly base stylesheet is unavailable.');
        }
        $markup = $this->views->make('pageassembly::render.document', [
            'document' => $tree,
            'assets' => $assets,
            'richText' => $this->richText,
            'widgets' => $this->widgets,
        ])->render();

        return new RenderedDocument(
            $markup,
            $baseCss.$this->styles->compile($tree, $defaults),
            $this->styles->effectiveDesign($tree, $defaults),
            $assets->images(),
            $context->styleNonce,
        );
    }
}
