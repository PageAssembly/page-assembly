<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Support\Facades\Route;

final class DocumentRoutes
{
    public static function register(): void
    {
        $uuid = '[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}';
        $middleware = config()->array('pageassembly.api.middleware');
        if (config()->boolean('pageassembly.editor.enabled')) {
            Route::get(trim(config()->string('pageassembly.api.prefix'), '/').'/documents/{document}/preview', [DocumentController::class, 'preview'])
                ->where('document', $uuid)
                ->middleware([DraftPreviewHeaders::class, ...$middleware])
                ->name('pageassembly.v1.documents.preview');
        }

        Route::prefix(config()->string('pageassembly.api.prefix'))
            ->name('pageassembly.v1.')
            ->middleware($middleware)
            ->where(['document' => $uuid, 'revision' => $uuid])
            ->controller(DocumentController::class)
            ->group(function (): void {
                if (config()->boolean('pageassembly.editor.enabled')) {
                    Route::get('documents/{document}/edit', 'edit')->name('documents.edit');
                }

                Route::get('documents', 'index')->name('documents.index');
                Route::post('documents', 'create')->name('documents.create');
                Route::get('documents/{document}', 'show')->name('documents.show');
                Route::put('documents/{document}', 'update')->name('documents.update');
                Route::delete('documents/{document}', 'delete')->name('documents.delete');
                Route::post('documents/{document}/duplicate', 'duplicate')->name('documents.duplicate');
                Route::put('documents/{document}/draft', 'saveDraft')->name('documents.draft');
                Route::get('documents/{document}/revisions', 'revisions')->name('revisions.index');
                Route::get('documents/{document}/revisions/{revision}', 'revision')->name('revisions.show');
                Route::post('documents/{document}/revisions/{revision}/restore', 'restore')->name('revisions.restore');
            });

        if (config()->boolean('pageassembly.editor.enabled')) {
            Route::prefix(config()->string('pageassembly.api.prefix').'/editor')->name('pageassembly.editor.')
                ->group(function (): void {
                    Route::get('canvas', [EditorAssets::class, 'canvas'])->name('canvas');
                    Route::get('assets/{asset}', [EditorAssets::class, 'asset'])->name('asset');
                });
        }
    }
}
