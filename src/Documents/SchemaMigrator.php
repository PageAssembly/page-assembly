<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use InvalidArgumentException;
use stdClass;

final class SchemaMigrator
{
    /** @var array<int, SchemaMigration> */
    private array $steps = [];

    /** @param iterable<SchemaMigration>|null $migrations */
    public function __construct(?iterable $migrations = null)
    {
        foreach ($migrations ?? [new UpgradeRichText] as $step) {
            $version = $step->fromVersion();
            if ($version < 1 || isset($this->steps[$version])) {
                throw new InvalidArgumentException('Each positive source version must have one migration.');
            }
            $this->steps[$version] = $step;
        }
    }

    public function upgrade(stdClass $document, int $targetVersion = DocumentSchema::VERSION): stdClass
    {
        $version = $document->schema_version ?? null;
        if (! is_int($version) || $version < 1 || $version > $targetVersion) {
            throw new InvalidDocument('/schema_version', 'unsupported_version');
        }

        $document = json_decode(json_encode($document, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        while ($version < $targetVersion) {
            $step = $this->steps[$version] ?? throw new InvalidDocument('/schema_version', 'missing_migration');
            $document = $step->migrate($document);
            if (($document->schema_version ?? null) !== ++$version) {
                throw new InvalidDocument('/schema_version', 'invalid_migration');
            }
        }

        return $document;
    }
}
