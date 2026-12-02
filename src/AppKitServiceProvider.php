<?php

namespace Odenis\AppKit;

use Illuminate\Support\ServiceProvider;
use Odenis\AppKit\Console\LangConflicts;
use Odenis\AppKit\Console\LangImportOverrides;

class AppKitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/odenis.php', 'odenis');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([LangConflicts::class, LangImportOverrides::class]);
        }

        $this->app->booted(fn () => AppKit::assertContract());
    }
}
