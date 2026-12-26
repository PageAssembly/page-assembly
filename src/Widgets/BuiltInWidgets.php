<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Widgets;

use PageAssembly\PageAssembly\Controls\Control;
use PageAssembly\PageAssembly\Controls\Section;
use PageAssembly\PageAssembly\Controls\Tab;

/** @internal */
final class BuiltInWidgets
{
    /** @return iterable<WidgetDefinition> */
    public static function definitions(): iterable
    {
        $layoutLabels = ['stack' => 'Vertical', 'row' => 'Horizontal', 'grid' => 'Grid'];
        $alignment = new Control('align', 'Alignment', 'select', ['left' => 'Left', 'center' => 'Center', 'right' => 'Right', 'start' => 'Start', 'end' => 'End']);
        $typography = new Section('Typography', [
            $alignment,
            new Control('font_family', 'Font family', 'text'),
            new Control('font_size', 'Font size', 'dimension'),
            new Control('font_weight', 'Font weight', 'select'),
            new Control('line_height', 'Line height', 'number'),
            new Control('font_token', 'Font token', 'select', tokens: 'fonts'),
            new Control('color', 'Text color', 'color'),
            new Control('color_token', 'Text color token', 'select', tokens: 'colors'),
            new Control('letter_spacing', 'Letter spacing (px)', 'number'),
            new Control('text_transform', 'Text case', 'select'),
        ]);
        $appearance = new Section('Appearance', [
            new Control('background_color', 'Background color', 'color'),
            new Control('background_token', 'Background color token', 'select', tokens: 'colors'),
            new Control('border_style', 'Border style', 'select'),
            new Control('border_width', 'Border width (px)', 'number'),
            new Control('border_color', 'Border color', 'color'),
            new Control('border_radius', 'Corner radius', 'dimension'),
            new Control('shadow', 'Shadow', 'select'),
        ]);
        $spacing = [new Control('padding', 'Padding (px)', 'number'), new Control('margin', 'Margin', 'dimension')];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $spacing[] = new Control('padding_'.$side, 'Padding '.$side, 'dimension');
            $spacing[] = new Control('margin_'.$side, 'Margin '.$side, 'dimension');
        }
        $advanced = new Tab('Advanced', 'styles', [
            new Section('Visibility and size', [
                new Control('visibility', 'Visibility', 'select'),
                new Control('width', 'Width', 'dimension'),
                new Control('max_width', 'Maximum width', 'dimension'),
                new Control('min_height', 'Minimum height', 'dimension'),
            ]),
            new Section('Spacing', $spacing),
        ]);
        $layout = new Section('Layout', [
            new Control('layout', 'Responsive layout', 'select', $layoutLabels),
            new Control('grid_columns', 'Grid columns', 'number'),
            new Control('gap', 'Gap (px)', 'number'),
            new Control('wrap', 'Flex wrap', 'select'),
            new Control('justify', 'Justify content', 'select'),
            new Control('items', 'Align items', 'select'),
        ]);

        $widgets = [
            'container' => [new Control('layout', 'Layout', 'select', $layoutLabels)],
            'heading' => [
                new Control('level', 'Heading level', 'select', array_combine(range(1, 6), ['H1', 'H2', 'H3', 'H4', 'H5', 'H6'])),
                new Control('text', 'Text', 'textarea', inline: true),
            ],
            'text' => [
                new Control('formatted', 'Formatted text', 'toggle'),
                new Control('text', 'Text', 'textarea', when: ['formatted' => false], inline: true),
                new Control('rich_text', 'Rich text', 'rich-text', when: ['formatted' => true]),
                new Control('details', 'List items', 'repeater'),
            ],
            'image' => [new Control('asset_id', 'Media asset ID', 'media'), new Control('alt', 'Alternative text', 'textarea')],
            'button' => [new Control('label', 'Text', 'textarea', inline: true), new Control('url', 'Link URL', 'url')],
        ];
        $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/document/v2.schema.json'), true, flags: JSON_THROW_ON_ERROR);
        $insertion = ['heading' => ['text' => 'Heading'], 'text' => ['text' => 'Write something here.'], 'button' => ['label' => 'Button']];
        $paletteOrder = 0;
        foreach ($widgets as $kind => $controls) {
            $id = 'pageassembly:'.$kind;
            $contract = $schema['x-pageassembly']['widgets'][$id][1];
            yield new WidgetDefinition(
                id: $id,
                version: 1,
                label: $kind,
                category: 'basic',
                icon: $kind,
                acceptsChildren: $contract['children'],
                props: $contract['props'],
                defaults: $contract['defaults'],
                controls: [
                    new Tab('Content', 'props', [new Section('Content', $controls)]),
                    new Tab('Style', 'styles', $kind === 'container' ? [$layout, $typography, $appearance] : [$typography, $appearance]),
                    $advanced,
                ],
                bladeView: $kind === 'container' ? null : 'pageassembly::render.widgets.'.$kind,
                canvas: $kind,
                insertion: $insertion[$kind] ?? [],
                paletteOrder: $paletteOrder++,
            );
        }
    }
}
