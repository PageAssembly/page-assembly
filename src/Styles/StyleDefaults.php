<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Styles;

use PageAssembly\PageAssembly\Documents\DocumentSchema;
use stdClass;

final class StyleDefaults
{
    public static function configured(DocumentSchema $schema = new DocumentSchema): stdClass
    {
        $settings = (object) [
            'tokens' => (object) [
                'colors' => (object) config()->array('pageassembly.styles.colors', []),
                'fonts' => (object) config()->array('pageassembly.styles.fonts', []),
            ],
        ];
        $breakpoints = config('pageassembly.styles.breakpoints');
        if ($breakpoints !== null) {
            $settings->breakpoints = is_array($breakpoints) ? (object) $breakpoints : $breakpoints;
        }
        $schema->validateStyleSettings($settings);

        return $settings;
    }
}
