<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Rendering;

use Closure;
use Illuminate\Contracts\Cache\Factory;
use PageAssembly\PageAssembly\Documents\DocumentScope;
use PageAssembly\PageAssembly\Documents\PublicationArtifact;
use Throwable;

/** @internal Only for artifacts selected by the scoped publication reader. */
final readonly class PublicationCache
{
    public function __construct(private Factory $cache) {}

    /**
     * @param  Closure(): array{html: string, css: string}  $load
     * @return array{html: string, css: string}
     */
    public function payload(DocumentScope $scope, PublicationArtifact $artifact, Closure $load): array
    {
        $ttl = config()->integer('pageassembly.publication_cache.ttl');
        $namespace = config('pageassembly.publication_cache.namespace') ?? config('app.key');
        if (! config()->boolean('pageassembly.publication_cache.enabled') || $ttl <= 0
            || ! is_string($namespace) || $namespace === '' || $artifact->getConnection()->transactionLevel() > 0) {
            return $load();
        }

        $key = 'pageassembly:publication:v1:'.hash('sha256', serialize([
            $namespace, $artifact->getTable(), $scope->ownerKey(), $scope->tenantKey(),
            $artifact->document_id, $artifact->id, $artifact->revision_id, $artifact->locale,
            $artifact->revision_checksum, $artifact->renderer_version,
            $artifact->getRawOriginal('design_settings'), $artifact->getRawOriginal('asset_dependencies'),
        ]));

        try {
            $store = $this->cache->store(config('pageassembly.publication_cache.store'));
            $cached = $store->get($key);
        } catch (Throwable) {
            return $load();
        }
        if (is_array($cached) && is_string($cached['html'] ?? null) && is_string($cached['css'] ?? null)) {
            return ['html' => $cached['html'], 'css' => $cached['css']];
        }

        $payload = $load();
        try {
            $store->put($key, $payload, $ttl);
        } catch (Throwable) {
            // The cache is optional. The database read remains authoritative.
        }

        return $payload;
    }
}
