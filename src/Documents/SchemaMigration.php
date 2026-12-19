<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use stdClass;

interface SchemaMigration
{
    public function fromVersion(): int;

    public function migrate(stdClass $document): stdClass;
}
