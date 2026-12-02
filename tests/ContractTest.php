<?php

namespace Odenis\AppKit\Tests;

use Odenis\AppKit\AppKit;
use RuntimeException;

class ContractTest extends TestCase
{
    private int $contract = AppKit::CONTRACT;
    private array $extraProviders = [];

    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), $this->extraProviders);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('odenis.contract', $this->contract);
    }

    public function test_an_app_without_packages_needs_nothing(): void
    {
        config(['odenis.contract' => 0]);

        AppKit::assertContract();

        $this->assertSame([], AppKit::packages());
    }

    public function test_a_package_in_an_app_that_does_not_implement_the_contract_fails_loudly(): void
    {
        config(['odenis.contract' => 0]);
        AppKit::registerPackage('odenis/chat-laravel');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('odenis/chat-laravel necesita que la aplicación implemente el contrato 1');

        AppKit::assertContract();
    }

    public function test_the_app_that_declares_the_contract_passes(): void
    {
        AppKit::registerPackage('odenis/chat-laravel');

        AppKit::assertContract();

        $this->assertArrayHasKey('odenis/chat-laravel', AppKit::packages());
    }

    public function test_the_check_runs_when_the_app_boots(): void
    {
        $this->contract = 0;
        $this->extraProviders = [FakePackageProvider::class];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('odenis/fake');

        $this->createApplication();
    }

    public function test_an_app_that_implements_it_boots_with_the_package(): void
    {
        $this->extraProviders = [FakePackageProvider::class];

        $app = $this->createApplication();

        $this->assertTrue($app->isBooted());
    }
}

class FakePackageProvider extends \Illuminate\Support\ServiceProvider
{
    public function register(): void
    {
        AppKit::registerPackage('odenis/fake');
    }
}
