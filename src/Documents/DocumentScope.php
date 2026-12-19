<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use InvalidArgumentException;

final readonly class DocumentScope
{
    public function __construct(
        public string $owner,
        public string $author,
        public ?string $tenant = null,
    ) {
        foreach (array_filter([$owner, $author, $tenant], static fn ($value) => $value !== null) as $key) {
            if ($key === '' || strlen($key) > 100 || preg_match('/[[:cntrl:]]/u', $key) !== 0) {
                throw new InvalidArgumentException('Scope identifiers must contain between 1 and 100 bytes.');
            }
        }
    }

    public function ownerKey(): string
    {
        return bin2hex($this->owner);
    }

    public function tenantKey(): string
    {
        return bin2hex($this->tenant ?? '');
    }
}
