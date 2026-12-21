<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use JsonSerializable;
use stdClass;

final readonly class CanonicalDocument implements JsonSerializable
{
    /** @param list<stdClass> $elements */
    public function __construct(
        public string $documentId,
        public stdClass $settings,
        public array $elements,
        public int $schemaVersion = DocumentSchema::VERSION,
    ) {}

    public function jsonSerialize(): stdClass
    {
        return (object) [
            'schema_version' => $this->schemaVersion,
            'document_id' => $this->documentId,
            'settings' => $this->settings,
            'elements' => $this->elements,
        ];
    }
}
