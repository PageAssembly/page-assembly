<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

final class OwnerScopeResolver implements ScopeResolver
{
    public function resolve(Authenticatable $actor, Request $request): ?DocumentScope
    {
        if (config()->boolean('pageassembly.tenancy')) {
            return null;
        }

        $identifier = $actor->getAuthIdentifier();
        if ((! is_string($identifier) && ! is_int($identifier)) || (string) $identifier === '' || strlen((string) $identifier) > 100 || preg_match('/[[:cntrl:]]/u', (string) $identifier) !== 0) {
            return null;
        }

        return new DocumentScope(owner: (string) $identifier, author: (string) $identifier);
    }
}
