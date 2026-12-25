<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $owner_id
 * @property string $slug
 * @property string $locale
 * @property string|null $draft_revision_id
 * @property string|null $published_revision_id
 * @property string|null $published_artifact_id
 * @property string|null $previous_artifact_id
 * @property int $lock_version
 */
final class Document extends Model
{
    use SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = ['lock_version' => 'integer'];

    public function getTable(): string
    {
        return config()->string('pageassembly.tables.documents');
    }
}
