<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Odenis\AppKit\AppKit;
use Odenis\AppKit\AppKitServiceProvider;
use Odenis\AppKit\Lang\LangFiles;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [AppKitServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('odenis.contract', AppKit::CONTRACT);
        $app['config']->set('app.available_locales', ['es']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->app['migrator']->path(__DIR__ . '/Fixtures/app');
    }

    protected function setUp(): void
    {
        AppKit::forget();
        LangFiles::flushTableCheck();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        AppKit::forget();
        parent::tearDown();
    }
}
