<?php

namespace Odenis\AppKit\Tests\Fixtures;

use Illuminate\Support\Facades\Storage;
use Odenis\AppKit\Console\PackageUninstaller;

class FakeUninstall extends PackageUninstaller
{
    protected $signature = 'fake:uninstall' . PackageUninstaller::OPTIONS;

    public static array $warnings = [];

    protected function packageName(): string
    {
        return 'odenis/fake';
    }

    protected function viewKeys(): array
    {
        return ['fake_screen'];
    }

    protected function layoutKeys(): array
    {
        return ['fake_widget'];
    }

    protected function notificationCodes(): array
    {
        return ['fake_done'];
    }

    protected function tables(): array
    {
        return ['fake_items'];
    }

    protected function migrationsPath(): string
    {
        return __DIR__ . '/migrations';
    }

    protected function files(): ?array
    {
        return [
            'table' => 'fake_items', 'column' => 'file', 'label' => 'archivos falsos',
            'directory' => 'users/{user}/fake', 'where' => 'disco local',
            'delete' => fn (string $path) => Storage::disk('local')->delete($path),
        ];
    }

    protected function warnings(): array
    {
        return self::$warnings;
    }
}
