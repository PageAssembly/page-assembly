<?php

return [
    'tables' => [
        'documents' => 'pa_documents',
        'revisions' => 'pa_revisions',
    ],
    'tenancy' => false,
    'styles' => [
        'breakpoints' => null,
        'colors' => [],
        'fonts' => [],
    ],
    'editor' => ['enabled' => false],
    'api' => [
        'enabled' => false,
        'prefix' => 'page-assembly/api/v1',
        'middleware' => ['web', 'auth', 'throttle:pageassembly-documents'],
        'requests_per_minute' => 60,
    ],
];
