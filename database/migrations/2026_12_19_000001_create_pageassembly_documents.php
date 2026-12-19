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

        Schema::create($documents, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 200);
            $table->string('owner_id', 200);
            $table->string('slug', 120);
            $table->string('locale', 35);
            $table->uuid('draft_revision_id')->nullable();
            $table->uuid('published_revision_id')->nullable();
            $table->unsignedBigInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'owner_id', 'locale', 'slug']);
        });

        Schema::create($revisions, function (Blueprint $table) use ($documents): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained($documents)->restrictOnDelete();
            $table->unsignedInteger('schema_version');
            $table->unsignedBigInteger('number');
            $table->longText('snapshot');
            $table->char('checksum', 64);
            $table->string('author_id', 100);
            $table->timestamp('created_at');
            $table->unique(['document_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config()->string('pageassembly.tables.revisions'));
        Schema::dropIfExists(config()->string('pageassembly.tables.documents'));
    }
};
