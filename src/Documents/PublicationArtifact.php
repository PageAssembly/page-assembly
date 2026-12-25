<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $document_id
 * @property string $revision_id
 * @property string $revision_checksum
 * @property int $renderer_version
 * @property string $locale
 * @property string $html
 * @property string $css
 * @property array{breakpoints: array{tablet: int, mobile: int}, tokens: array<string, array<string, string>>} $design_settings
 * @property array<string, string> $asset_dependencies
 * @property string $author_id
 * @property Carbon $created_at
 */
final class PublicationArtifact extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $keyType = 'string';

    protected $casts = ['renderer_version' => 'integer', 'design_settings' => 'array', 'asset_dependencies' => 'array'];

    public function getTable(): string
    {
        return config()->string('pageassembly.tables.publications');
    }

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Publication artifacts are immutable.');
        });
        self::deleting(static function (): never {
            throw new LogicException('Publication artifacts are immutable.');
        });
    }
}
