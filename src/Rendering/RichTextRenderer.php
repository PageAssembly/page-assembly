<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Illuminate\Support\HtmlString;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use stdClass;

/** @internal Projects the structured rich text of a validated canonical document. */
final readonly class RichTextRenderer
{
    private const array BLOCKS = [
        'doc' => 'div',
        'paragraph' => 'p',
        'blockquote' => 'blockquote',
        'bulletList' => 'ul',
        'orderedList' => 'ol',
        'listItem' => 'li',
    ];

    private const array MARKS = [
        'bold' => 'strong',
        'italic' => 'em',
        'underline' => 'u',
        'strike' => 's',
        'code' => 'code',
    ];

    public function __construct(private DocumentSchema $schema) {}

    public function render(stdClass $document): HtmlString
    {
        return new HtmlString($this->node($document));
    }

    private function node(stdClass $node): string
    {
        if ($node->type === 'text' || $node->type === 'hardBreak') {
            $html = $node->type === 'text' ? e($node->text) : '<br>';
            foreach (array_reverse($node->marks ?? []) as $mark) {
                if (isset(self::MARKS[$mark->type])) {
                    $tag = self::MARKS[$mark->type];
                    $html = "<{$tag}>{$html}</{$tag}>";
                } elseif ($mark->type === 'link' && $this->schema->isSafeUrl($mark->attrs->href)) {
                    $html = '<a href="'.e($mark->attrs->href).'">'.$html.'</a>';
                }
            }

            return $html;
        }

        $html = implode('', array_map($this->node(...), $node->content ?? []));
        if ($node->type === 'codeBlock') {
            return '<pre><code>'.$html.'</code></pre>';
        }

        $level = $node->attrs->level ?? null;
        $tag = $node->type === 'heading' && in_array($level, [1, 2, 3, 4, 5, 6], true)
            ? 'h'.$level
            : self::BLOCKS[$node->type] ?? null;
        if ($tag === null) {
            return '';
        }

        $alignment = $node->attrs->textAlign ?? null;
        $attributes = $node->type === 'doc' ? ' class="rich-text"' : '';
        if (in_array($alignment, ['left', 'center', 'right', 'justify'], true)) {
            $attributes .= ' class="rich-align-'.$alignment.'"';
        }
        if ($node->type === 'orderedList' && isset($node->attrs->start)) {
            $attributes .= ' start="'.(int) $node->attrs->start.'"';
        }

        return "<{$tag}{$attributes}>{$html}</{$tag}>";
    }
}
