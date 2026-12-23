<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DraftPreviewHeaders
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->add([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::policy());
        }

        return $response;
    }

    public static function policy(?string $nonce = null): string
    {
        $script = $nonce === null ? '' : "; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'";

        return "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox".($nonce === null ? '' : ' allow-scripts').$script;
    }
}
