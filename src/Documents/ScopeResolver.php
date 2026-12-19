<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

interface ScopeResolver
{
    public function resolve(Authenticatable $actor, Request $request): ?DocumentScope;
}
