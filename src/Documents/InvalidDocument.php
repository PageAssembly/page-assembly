<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use DomainException;

final class InvalidDocument extends DomainException
{
    public function __construct(public readonly string $path, public readonly string $reason)
    {
        parent::__construct("Invalid document at {$path}: {$reason}.");
    }
}
