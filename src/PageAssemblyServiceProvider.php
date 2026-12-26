<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use PageAssembly\PageAssembly\Documents\Document;
use PageAssembly\PageAssembly\Documents\DocumentPolicy;
use PageAssembly\PageAssembly\Documents\DocumentRepository;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use PageAssembly\PageAssembly\Documents\OwnerScopeResolver;
use PageAssembly\PageAssembly\Documents\ScopeResolver;
use PageAssembly\PageAssembly\Http\DocumentRoutes;
use PageAssembly\PageAssembly\Rendering\PublishedRenderer;
use PageAssembly\PageAssembly\Widgets\WidgetRegistry;

final class PageAssemblyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $middleware = config('pageassembly.api.middleware');
        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/pageassembly.php', 'pageassembly');
        if (is_array($middleware)) {
            config(['pageassembly.api.middleware' => $middleware]);
        }
        $this->app->bindIf(ScopeResolver::class, OwnerScopeResolver::class);
        $this->app->singleton(WidgetRegistry::class);
        $this->app->singleton(DocumentSchema::class, static fn (Application $app): DocumentSchema => new DocumentSchema(
            registry: $app->make(WidgetRegistry::class),
        ));
        $this->app->bind(PublishedRenderer::class, static function (Application $app): PublishedRenderer {
            // Share the collector within the current request, including in long-lived workers.
            $attributes = $app->make(Request::class)->attributes;
            $renderer = $attributes->get(PublishedRenderer::class);
            if ($renderer instanceof PublishedRenderer) {
                return $renderer;
            }

            $renderer = new PublishedRenderer($app->make(DocumentRepository::class));
            $attributes->set(PublishedRenderer::class, $renderer);

            return $renderer;
        });
    }

    public function boot(): void
    {
        $this->app->booted(fn () => $this->app->make(WidgetRegistry::class)->seal());
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'pageassembly');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'pageassembly');
        $this->publishes([__DIR__.'/../config/pageassembly.php' => config_path('pageassembly.php')], 'pageassembly-config');

        if (Gate::getPolicyFor(Document::class) === null) {
            Gate::policy(Document::class, DocumentPolicy::class);
        }
        if (! config()->boolean('pageassembly.api.enabled')) {
            return;
        }

        RateLimiter::for('pageassembly-documents', static function (Request $request): Limit {
            $actor = ($request->getUserResolver())();
            $id = $actor instanceof Authenticatable ? $actor->getAuthIdentifier() : null;
            $key = is_string($id) || is_int($id) ? 'user:'.$id : 'ip:'.$request->ip();

            return Limit::perMinute(config()->integer('pageassembly.api.requests_per_minute'))->by($key);
        });

        if (! $this->app->routesAreCached()) {
            DocumentRoutes::register();
        }
    }
}
