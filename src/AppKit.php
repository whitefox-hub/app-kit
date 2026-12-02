<?php

namespace Odenis\AppKit;

use RuntimeException;

final class AppKit
{
    public const CONTRACT = 1;

    private static array $packages = [];

    public static function registerPackage(string $name, ?string $langDir = null, array $layouts = []): void
    {
        self::$packages[$name] = [
            'name' => $name,
            'lang_dir' => $langDir ? rtrim($langDir, '/') : null,
            'layouts' => array_values($layouts),
        ];
    }

    public static function packages(): array
    {
        return self::$packages;
    }

    public static function package(string $name): ?array
    {
        return self::$packages[$name] ?? null;
    }

    public static function langDirs(): array
    {
        return array_values(array_filter(array_column(self::$packages, 'lang_dir')));
    }

    public static function layouts(): array
    {
        return array_values(array_unique(array_merge(...array_values(array_column(self::$packages, 'layouts')) ?: [[]])));
    }

    public static function forget(): void
    {
        self::$packages = [];
    }

    public static function assertContract(): void
    {
        if (self::$packages === []) {
            return;
        }

        $declared = (int) config('odenis.contract', 0);

        if ($declared < self::CONTRACT) {
            throw new RuntimeException(sprintf(
                'odenis/app-kit: %s necesita que la aplicación implemente el contrato %d (config/odenis.php declara %d). Ver "Adoptar app-kit" en el README de odenis/app-kit.',
                implode(', ', array_keys(self::$packages)),
                self::CONTRACT,
                $declared,
            ));
        }
    }
}
