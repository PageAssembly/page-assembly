<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use PageAssembly\PageAssembly\Documents\Document;

/** @mixin Document */
final class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'locale' => $this->locale,
            'draft_revision_id' => $this->draft_revision_id,
            'published_revision_id' => $this->published_revision_id,
            'lock_version' => $this->lock_version,
        ];
    }
}
