<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Documents;

final readonly class DocumentMetadata
{
    public string $slug;

    public string $locale;

    public function __construct(mixed $slug, mixed $locale)
    {
        if (! is_string($slug) || strlen($slug) > 120 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1) {
            throw new InvalidDocument('/slug', 'format');
        }
        if (! is_string($locale) || strlen($locale) > 35 || preg_match('/\A[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*\z/', $locale) !== 1) {
            throw new InvalidDocument('/locale', 'format');
        }

        $this->slug = $slug;
        $this->locale = strtolower($locale);
    }
}
