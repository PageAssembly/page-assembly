<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use PageAssembly\PageAssembly\Documents\Document;
use PageAssembly\PageAssembly\Documents\DocumentRepository;
use PageAssembly\PageAssembly\Documents\DocumentScope;
use PageAssembly\PageAssembly\Documents\PublicationArtifact;
use RuntimeException;

/** Assemble published fragments and their dependencies for the current host response. */
final class PublishedRenderer
{
    /** @var array<string, PublicationArtifact> */
    private array $selected = [];

    /** @var array<string, string> */
    private array $stylesheets = [];

    /** @var array<string, string> */
    private array $images = [];

    public function __construct(private readonly DocumentRepository $documents) {}

    /** @param Closure(DocumentScope, string): bool $allows Host authorization for this document and scope. */
    public function render(DocumentScope $scope, string $documentId, Closure $allows): ?HtmlString
    {
        $documentId = strtolower($documentId);
        if (! Str::isUuid($documentId) || $allows($scope, $documentId) !== true) {
            return null;
        }

        $key = $scope->ownerKey().':'.$scope->tenantKey().':'.$documentId;
        $artifact = $this->selected[$key] ?? $this->select($scope, $documentId);
        if ($artifact === null) {
            return null;
        }

        $this->selected[$key] = $artifact;
        $this->stylesheets[hash('sha256', $artifact->css)] = $artifact->css;
        foreach ($artifact->asset_dependencies as $url) {
            $this->images[$url] = $url;
        }

        return new HtmlString($artifact->html);
    }

    /** Emit once in the host layout, after collecting its fragments. */
    public function styles(?string $nonce = null): HtmlString
    {
        if ($this->stylesheets === []) {
            return new HtmlString;
        }

        $attribute = $nonce === null ? '' : ' nonce="'.e($nonce).'"';
        $css = implode("\n", $this->stylesheets);

        return new HtmlString("<style{$attribute}>\n{$css}\n</style>");
    }

    /** @return list<string> Unique stored image URLs, sorted for deterministic host asset handling. */
    public function imageUrls(): array
    {
        $urls = array_values($this->images);
        sort($urls, SORT_STRING);

        return $urls;
    }

    private function select(DocumentScope $scope, string $documentId): ?PublicationArtifact
    {
        try {
            return $this->documents->activePublication($scope, $documentId);
        } catch (AuthorizationException) {
            return null;
        } catch (ModelNotFoundException $exception) {
            if ($exception->getModel() === Document::class) {
                return null;
            }

            throw new RuntimeException('An active PageAssembly publication artifact is missing.', previous: $exception);
        }
    }
}
