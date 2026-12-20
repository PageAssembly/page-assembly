<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use stdClass;

final readonly class DocumentRepository
{
    public function __construct(private DocumentSchema $schema, private SchemaMigrator $migrator) {}

    /** @return CursorPaginator<int, Document> */
    public function listDocuments(DocumentScope $scope): CursorPaginator
    {
        return $this->documents($scope)->orderBy('id')->cursorPaginate(25);
    }

    /** @return Builder<Document> */
    private function documents(DocumentScope $scope): Builder
    {
        return Document::query()->where('tenant_id', $this->tenantKey($scope))->where('owner_id', $scope->ownerKey());
    }

    public function find(DocumentScope $scope, string $id): Document
    {
        return $this->documents($scope)->findOrFail($id);
    }

    /** @return CursorPaginator<int, Revision> */
    public function listRevisions(DocumentScope $scope, string $id): CursorPaginator
    {
        $this->find($scope, $id);

        return $this->revisions($scope, $id)->orderByDesc('number')
            ->cursorPaginate(25, ['id', 'document_id', 'number', 'schema_version', 'checksum', 'author_id', 'created_at']);
    }

    /** @return Builder<Revision> */
    private function revisions(DocumentScope $scope, string $id): Builder
    {
        return Revision::query()->where('document_id', $id)
            ->whereIn('document_id', $this->documents($scope)->whereKey($id)->select('id'));
    }

    public function revision(DocumentScope $scope, string $id, string $revision): Revision
    {
        return $this->revisions($scope, $id)->findOrFail($revision);
    }

    public function draft(DocumentScope $scope, Document $document): Revision
    {
        if ($document->trashed()) {
            throw (new ModelNotFoundException)->setModel(Document::class, [$document->id]);
        }

        if ($document->draft_revision_id === null) {
            throw new LogicException('A persisted active document must have a draft revision.');
        }

        // Use the pointer captured with this document version. An in-flight response
        // can finish if a later request soft-deletes the already selected document.
        return Revision::query()->where('document_id', $document->id)
            ->whereIn('document_id', $this->documents($scope)->withTrashed()->whereKey($document->id)->select('id'))
            ->findOrFail($document->draft_revision_id);
    }

    public function create(DocumentScope $scope, DocumentMetadata $metadata): Document
    {
        $tree = new CanonicalDocument((string) Str::uuid(), new stdClass, []);

        return $this->insert($scope, $metadata, $tree);
    }

    public function duplicate(DocumentScope $scope, Document $source, DocumentMetadata $metadata): Document
    {
        $tree = $this->readSnapshot($this->draft($scope, $source));
        $this->replaceNodeIds($tree->elements);

        return $this->insert($scope, $metadata, new CanonicalDocument((string) Str::uuid(), $tree->settings, $tree->elements));
    }

    public function readSnapshot(Revision $revision): CanonicalDocument
    {
        if (hash('sha256', $revision->snapshot) !== $revision->checksum) {
            throw new LogicException('Revision checksum mismatch.');
        }

        if ($revision->schema_version === DocumentSchema::VERSION) {
            $document = $this->schema->decode($revision->snapshot);
        } else {
            $tree = $this->schema->parse($revision->snapshot);
            if (! $tree instanceof stdClass || ($tree->schema_version ?? null) !== $revision->schema_version) {
                throw new LogicException('Revision snapshot does not match its schema version.');
            }

            $document = $this->schema->normalize($this->migrator->upgrade($tree));
        }

        if ($document->documentId !== $revision->document_id) {
            throw new LogicException('Revision snapshot does not match its document.');
        }

        return $document;
    }

    public function save(DocumentScope $scope, string $id, int $version, CanonicalDocument $tree): Document
    {
        $tree = $this->schema->normalize($tree);
        if ($tree->documentId !== $id) {
            throw new InvalidDocument('/document_id', 'document_id_mismatch');
        }

        return DB::transaction(function () use ($scope, $id, $version, $tree): Document {
            $document = $this->claim($scope, $id, $version);
            $this->append($scope, $document, $tree);

            return $document;
        }, attempts: 3);
    }

    public function restore(DocumentScope $scope, string $id, int $version, string $revision): Document
    {
        return $this->save($scope, $id, $version, $this->readSnapshot($this->revision($scope, $id, $revision)));
    }

    public function update(DocumentScope $scope, string $id, int $version, DocumentMetadata $metadata): Document
    {
        return DB::transaction(function () use ($scope, $id, $version, $metadata): Document {
            $document = $this->claim($scope, $id, $version);
            $document->slug = $metadata->slug;
            $document->locale = $metadata->locale;
            if (! $document->save()) {
                throw new LogicException('Document write cancelled.');
            }

            return $document;
        }, attempts: 3);
    }

    public function delete(DocumentScope $scope, string $id, int $version): void
    {
        DB::transaction(function () use ($scope, $id, $version): void {
            $document = $this->claim($scope, $id, $version);
            if (! $document->delete()) {
                throw new LogicException('Document deletion cancelled.');
            }
        }, attempts: 3);
    }

    private function insert(DocumentScope $scope, DocumentMetadata $metadata, CanonicalDocument $tree): Document
    {
        return DB::transaction(function () use ($scope, $metadata, $tree): Document {
            $document = new Document;
            $document->id = $tree->documentId;
            $document->tenant_id = $this->tenantKey($scope);
            $document->owner_id = $scope->ownerKey();
            $document->slug = $metadata->slug;
            $document->locale = $metadata->locale;
            $document->lock_version = 1;
            if (! $document->save()) {
                throw new LogicException('Document write cancelled.');
            }
            $this->append($scope, $document, $tree);

            return $document;
        }, attempts: 3);
    }

    private function claim(DocumentScope $scope, string $id, int $version): Document
    {
        // Acquire the write lock with a compare-and-swap before adding a revision.
        $affected = $this->documents($scope)->whereKey($id)->where('lock_version', $version)
            ->update(['lock_version' => $version + 1]);

        if ($affected !== 1) {
            $this->find($scope, $id);

            throw new StaleDocument;
        }

        return $this->find($scope, $id);
    }

    private function append(DocumentScope $scope, Document $document, CanonicalDocument $tree): void
    {
        $snapshot = $this->schema->encode($tree);
        $revision = new Revision;
        $revision->id = (string) Str::uuid();
        $revision->document_id = $document->id;
        $revision->schema_version = DocumentSchema::VERSION;
        $revision->number = $document->lock_version;
        $revision->snapshot = $snapshot;
        $revision->checksum = hash('sha256', $snapshot);
        $revision->author_id = $scope->author;
        if (! $revision->save()) {
            throw new LogicException('Revision write cancelled.');
        }

        $document->draft_revision_id = $revision->id;
        if (! $document->save()) {
            throw new LogicException('Draft pointer write cancelled.');
        }
    }

    private function tenantKey(DocumentScope $scope): string
    {
        if (config()->boolean('pageassembly.tenancy') && $scope->tenant === null) {
            throw new AuthorizationException('PageAssembly requires an explicit tenant.');
        }

        return $scope->tenantKey();
    }

    private function replaceNodeIds(mixed $nodes): void
    {
        foreach ($nodes as $node) {
            $node->id = (string) Str::uuid();
            $this->replaceNodeIds($node->children);
        }
    }
}
