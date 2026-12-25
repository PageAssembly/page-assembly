<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $documents = config()->string('pageassembly.tables.documents');
        $revisions = config()->string('pageassembly.tables.revisions');

        Schema::create(config()->string('pageassembly.tables.publications'), function (Blueprint $table) use ($documents, $revisions): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained($documents)->restrictOnDelete();
            $table->foreignUuid('revision_id')->constrained($revisions)->restrictOnDelete();
            $table->char('revision_checksum', 64);
            $table->unsignedInteger('renderer_version');
            $table->string('locale', 35);
            $table->longText('html');
            $table->longText('css');
            $table->text('design_settings');
            $table->longText('asset_dependencies');
            $table->string('author_id', 100);
            $table->timestamp('created_at');
        });

        Schema::table($documents, function (Blueprint $table): void {
            $table->uuid('published_artifact_id')->nullable();
            $table->uuid('previous_artifact_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config()->string('pageassembly.tables.documents'), function (Blueprint $table): void {
            $table->dropColumn(['published_artifact_id', 'previous_artifact_id']);
        });
        Schema::dropIfExists(config()->string('pageassembly.tables.publications'));
    }
};
