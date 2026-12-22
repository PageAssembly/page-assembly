<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use PageAssembly\PageAssembly\Documents\DocumentScope;

final class EditorAppearance
{
    /** @return array{theme: string, scheme: string, scope: string|null} */
    public static function configured(Authenticatable $actor, DocumentScope $scope): array
    {
        /** @var array{defaultTheme: string, defaultScheme: string, defaultNamespace: string, themes: array<string, mixed>, schemes: array<string, string>} $registry */
        $registry = json_decode((string) file_get_contents(__DIR__.'/../../resources/editor/themes.json'), true, flags: JSON_THROW_ON_ERROR);
        $theme = config('pageassembly.editor.default_theme');
        $scheme = config('pageassembly.editor.default_scheme');
        $namespace = config('pageassembly.editor.preference_namespace');
        if (! is_string($namespace) || preg_match('/\A[a-zA-Z0-9._-]{1,64}\z/', $namespace) !== 1) {
            $namespace = $registry['defaultNamespace'];
        }

        $key = config('app.key');
        $actorId = $actor->getAuthIdentifier();

        return [
            'theme' => is_string($theme) && isset($registry['themes'][$theme]) ? $theme : $registry['defaultTheme'],
            'scheme' => is_string($scheme) && isset($registry['schemes'][$scheme]) ? $scheme : $registry['defaultScheme'],
            'scope' => is_string($key) && $key !== '' && (is_string($actorId) || is_int($actorId)) && (string) $actorId !== ''
                ? hash_hmac('sha256', serialize([$namespace, $actor::class, (string) $actorId, $scope->tenant]), $key)
                : null,
        ];
    }
}
