<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $document_id
 * @property int $schema_version
 * @property int $number
 * @property string $snapshot
 * @property string $checksum
 * @property string $author_id
 * @property Carbon $created_at
 */
final class Revision extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $keyType = 'string';

    protected $casts = ['schema_version' => 'integer', 'number' => 'integer'];

    public function getTable(): string
    {
        return config()->string('pageassembly.tables.revisions');
    }

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Revisions are immutable.');
        });
        self::deleting(static function (): never {
            throw new LogicException('Revisions are immutable.');
        });
    }
}
