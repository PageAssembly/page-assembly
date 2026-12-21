<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use PageAssembly\PageAssembly\Documents\Document;
use PageAssembly\PageAssembly\Documents\DocumentPolicy;
use PageAssembly\PageAssembly\Documents\OwnerScopeResolver;
use PageAssembly\PageAssembly\Documents\ScopeResolver;
use PageAssembly\PageAssembly\Http\DocumentRoutes;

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
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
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

        if (config()->boolean('pageassembly.editor.enabled')) {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'pageassembly');
        }

        if (! $this->app->routesAreCached()) {
            DocumentRoutes::register();
        }
    }
}
