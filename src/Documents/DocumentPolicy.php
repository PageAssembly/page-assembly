<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Contracts\Auth\Authenticatable;

final class DocumentPolicy
{
    public function viewAny(Authenticatable $actor, DocumentScope $scope): bool
    {
        $id = $actor->getAuthIdentifier();

        return (is_string($id) || is_int($id)) && (string) $id === $scope->owner && (string) $id === $scope->author;
    }

    public function create(Authenticatable $actor, DocumentScope $scope): bool
    {
        return $this->viewAny($actor, $scope);
    }

    public function view(Authenticatable $actor, Document $document, DocumentScope $scope): bool
    {
        return $this->viewAny($actor, $scope)
            && $document->owner_id === $scope->ownerKey() && $document->tenant_id === $scope->tenantKey();
    }

    public function update(Authenticatable $actor, Document $document, DocumentScope $scope): bool
    {
        return $this->view($actor, $document, $scope);
    }

    public function delete(Authenticatable $actor, Document $document, DocumentScope $scope): bool
    {
        return $this->view($actor, $document, $scope);
    }
}
