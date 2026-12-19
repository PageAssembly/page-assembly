<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use PageAssembly\PageAssembly\Documents\Revision;

/** @mixin Revision */
final class RevisionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'number' => $this->number,
            'schema_version' => $this->schema_version,
            'checksum' => $this->checksum,
            'author_id' => $this->author_id,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
