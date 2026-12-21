<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Http\Response;
use PageAssembly\PageAssembly\Styles\StyleDefaults;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EditorAssets
{
    public function canvas(): Response
    {
        $nonce = base64_encode(random_bytes(18));

        return response()->view('pageassembly::canvas', ['nonce' => $nonce, 'styleDefaults' => StyleDefaults::configured()])->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self' 'nonce-{$nonce}'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'",
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function asset(string $asset): BinaryFileResponse
    {
        abort_unless(preg_match('/\A(?:host|canvas)\.(?:css|js)\z|\Achunk-[A-Za-z0-9_-]+\.js\z/', $asset) === 1, 404);
        $path = dirname(__DIR__, 2).'/resources/editor-dist/'.$asset;
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => str_ends_with($asset, '.css') ? 'text/css' : 'text/javascript',
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, no-cache',
        ]);
    }
}
