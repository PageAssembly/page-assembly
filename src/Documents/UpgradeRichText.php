<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use stdClass;

final class UpgradeRichText implements SchemaMigration
{
    public function fromVersion(): int
    {
        return 1;
    }

    public function migrate(stdClass $document): stdClass
    {
        $document = (new DocumentSchema(1))->normalize($document)->jsonSerialize();
        $this->convert($document->elements);
        $document->schema_version = 2;

        return $document;
    }

    /** @param list<stdClass> $nodes */
    private function convert(array $nodes): void
    {
        $marks = ['strong' => 'bold', 'emphasis' => 'italic', 'underline' => 'underline'];
        foreach ($nodes as $node) {
            if ($node->type === 'pageassembly:text' && $node->widget_version === 1 && isset($node->props->rich_text)) {
                $paragraph = (object) ['type' => 'paragraph'];
                foreach ($node->props->rich_text as $segment) {
                    if ($segment->text !== '') {
                        $text = (object) ['type' => 'text', 'text' => $segment->text];
                        if (isset($marks[$segment->mark])) {
                            $text->marks = [(object) ['type' => $marks[$segment->mark]]];
                        }
                        $paragraph->content[] = $text;
                    }
                }
                $node->props->rich_text = (object) ['type' => 'doc', 'content' => [$paragraph]];
            }
            $this->convert($node->children);
        }
    }
}
