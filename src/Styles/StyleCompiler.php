<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Styles;

use PageAssembly\PageAssembly\Documents\CanonicalDocument;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use stdClass;

final readonly class StyleCompiler
{
    /** @var array<string, mixed> */
    private array $manifest;

    public function __construct(private DocumentSchema $schema = new DocumentSchema)
    {
        $path = dirname(__DIR__, 2).'/resources/document/styles.json';
        $this->manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    public function compile(CanonicalDocument $document, ?stdClass $defaults = null): string
    {
        $defaults ??= new stdClass;
        $this->schema->validateStyleSettings($defaults);
        $tree = $this->schema->normalize($document);
        $scope = '[data-pa-document="'.$tree->documentId.'"]';
        $design = $this->effectiveDesign($tree, $defaults);
        $css = '';
        foreach ($this->manifest['states'] as $state) {
            foreach ($this->manifest['viewports'] as $viewport) {
                $rules = $this->rules($tree->elements, $scope, $viewport, $state, $design['tokens']);
                $css .= $rules !== '' && $viewport !== 'desktop'
                    ? '@media(max-width:'.$design['breakpoints'][$viewport].'px){'.$rules.'}'
                    : $rules;
            }
        }

        return $css;
    }

    /** @return array{breakpoints: array{tablet: int, mobile: int}, tokens: array<string, array<string, string>>} */
    public function effectiveDesign(CanonicalDocument $document, stdClass $defaults): array
    {
        $tokens = [];
        foreach ($this->manifest['tokens'] as $group => $builtIn) {
            $tokens[$group] = array_replace($builtIn, (array) ($defaults->tokens->{$group} ?? []), (array) ($document->settings->tokens->{$group} ?? []));
        }

        return ['breakpoints' => $this->breakpointWidths($document, $defaults), 'tokens' => $tokens];
    }

    /** @return array{tablet: int, mobile: int} */
    public function breakpointWidths(CanonicalDocument $document, stdClass $defaults): array
    {
        $limits = $document->settings->breakpoints ?? $defaults->breakpoints ?? (object) $this->manifest['breakpoints'];

        return ['tablet' => $limits->tablet, 'mobile' => $limits->mobile];
    }

    /**
     * @param  list<stdClass>  $nodes
     * @param  array<string, array<string, string>>  $design
     */
    private function rules(array $nodes, string $scope, string $viewport, string $state, array $design): string
    {
        $css = '';
        foreach ($nodes as $node) {
            $values = $node->styles->{$viewport}->{$state} ?? null;
            if ($values !== null) {
                $selector = $scope.' [data-node="'.$node->id.'"]'.$this->manifest['pseudo'][$state];
                $groups = ['node' => '', 'content' => '', 'children' => '', 'heading' => ''];
                foreach ($this->manifest['declarations'] as $key => $rule) {
                    [$target, $property, $format] = $rule;
                    $value = $values->{$key} ?? null;
                    if (isset($rule[3], $values->{$rule[3]})) {
                        $group = $format === 'font' ? 'fonts' : 'colors';
                        $value = $design[$group][$values->{$rule[3]}] ?? $value;
                    }
                    if ($value === null) {
                        continue;
                    }
                    $groups[$target] .= $property.':'.$this->value($format, $value).';';
                    if ($key === 'font_size' || $key === 'font_weight') {
                        $groups['heading'] .= $property.':inherit;';
                    }
                    if ($format === 'layout') {
                        $groups['children'] .= '--pa-layout:'.$value.';grid-template-columns:'.($value === 'grid' ? 'repeat(var(--pa-columns,2),minmax(0,1fr))' : 'none').';';
                    }
                }
                foreach ($groups as $target => $declarations) {
                    if ($declarations !== '') {
                        $css .= $selector.$this->manifest['targets'][$target].'{'.$declarations.'}';
                    }
                }
            }
            $css .= $this->rules($node->children, $scope, $viewport, $state, $design);
        }

        return $css;
    }

    private function value(string $format, mixed $value): string
    {
        return match ($format) {
            'dimension' => $value->value.$value->unit,
            'font' => in_array($value, $this->manifest['genericFonts'], true) ? $value : '"'.$value.'"',
            'px' => $value.'px',
            'tenths' => (string) ($value / 10),
            'shadow' => $this->manifest['shadows'][$value],
            'visibility' => $value === 'hidden' ? 'none' : 'revert',
            'layout' => $value === 'row' ? 'flex' : 'grid',
            default => (string) $value,
        };
    }
}
