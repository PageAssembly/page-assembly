<?php

return [
    'tables' => [
        'documents' => 'pa_documents',
        'revisions' => 'pa_revisions',
        'publications' => 'pa_publications',
    ],
    'tenancy' => false,
    'styles' => [
        'breakpoints' => null,
        'colors' => [],
        'fonts' => [],
    ],
    'editor' => [
        'enabled' => false,
        'default_theme' => 'workbench',
        'default_scheme' => 'system',
        'preference_namespace' => 'pageassembly',
    ],
    'api' => [
        'enabled' => false,
        'prefix' => 'page-assembly/api/v1',
        'middleware' => ['web', 'auth', 'throttle:pageassembly-documents'],
        'requests_per_minute' => 60,
    ],
];
