<?php

namespace Odenis\AppKit\Lang;

use Illuminate\Support\Facades\Schema;
use Odenis\AppKit\AppKit;

final class LangFiles
{
    private static ?bool $hasTable = null;

    public static function flushTableCheck(): void
    {
        self::$hasTable = null;
    }

    private static function hasTable(): bool
    {
        return self::$hasTable ??= Schema::hasTable('lang_overrides');
    }
    public static function read(array $component, string $locale): ?array
    {
        $underlying = self::underlying($component, $locale);
        if ($underlying === null) {
            return null;
        }

        $flat = self::flatten($underlying);
        foreach (self::overrides($component['key'], $locale) as $override) {
            if (array_key_exists($override->key, $flat)) {
                $underlying = self::set($underlying, $override->key, $override->value);
            }
        }

        return $underlying;
    }

    public static function underlying(array $component, string $locale): ?array
    {
        $package = self::package($component['key'], $locale);
        $app = self::app($component, $locale);

        if ($package === null) {
            return $app;
        }

        return $app === null ? $package : self::fill($app, $package);
    }

    public static function save(array $component, string $locale, array $content, ?int $userId = null): void
    {
        $underlying = self::flatten(self::underlying($component, $locale) ?? []);
        $existing = self::overrides($component['key'], $locale)->keyBy('key');

        foreach (self::flatten($content) as $key => $value) {
            if (!array_key_exists($key, $underlying)) {
                continue;
            }

            if ($underlying[$key] === $value) {
                $existing->get($key)?->delete();
                continue;
            }

            $override = $existing->get($key);
            if ($override) {
                if ($override->value !== $value) {
                    $override->update(['value' => $value, 'updated_by' => $userId]);
                }
            } else {
                LangOverride::create([
                    'component_key' => $component['key'],
                    'locale' => $locale,
                    'key' => $key,
                    'value' => $value,
                    'base' => $underlying[$key],
                    'updated_by' => $userId,
                ]);
            }
        }
    }

    public static function conflicts(array $component, string $locale): array
    {
        $underlying = self::flatten(self::underlying($component, $locale) ?? []);
        $conflicts = [];

        foreach (self::overrides($component['key'], $locale) as $override) {
            $removed = !array_key_exists($override->key, $underlying);
            $current = $removed ? null : $underlying[$override->key];
            if ($removed || $current !== $override->base) {
                $conflicts[] = [
                    'key' => $override->key,
                    'base' => $override->base,
                    'current' => $current,
                    'removed' => $removed,
                    'app' => $override->value,
                ];
            }
        }

        return $conflicts;
    }

    public static function keepApp(array $component, string $locale, string $key): void
    {
        $underlying = self::flatten(self::underlying($component, $locale) ?? []);
        $override = self::override($component['key'], $locale, $key);

        if (!$override) {
            return;
        }

        array_key_exists($key, $underlying)
            ? $override->update(['base' => $underlying[$key]])
            : $override->delete();
    }

    public static function takeUnderlying(array $component, string $locale, string $key): void
    {
        self::override($component['key'], $locale, $key)?->delete();
    }

    public static function forgetPackage(string $name, bool $dryRun = false): int
    {
        $dir = AppKit::package($name)['lang_dir'] ?? null;
        if (!$dir || !self::hasTable()) {
            return 0;
        }

        $deleted = 0;
        foreach (glob("{$dir}/*/*.json") ?: [] as $path) {
            $locale = basename(dirname($path));
            $componentKey = basename($path, '.json');
            $keys = array_keys(self::flatten(json_decode(file_get_contents($path), true) ?? []));
            $query = LangOverride::where('component_key', $componentKey)->where('locale', $locale)->whereIn('key', $keys);
            $deleted += $dryRun ? $query->count() : $query->delete();
        }

        return $deleted;
    }

    public static function package(string $key, string $locale): ?array
    {
        $content = null;

        foreach (AppKit::langDirs() as $dir) {
            $path = "{$dir}/{$locale}/{$key}.json";
            if (!is_file($path)) {
                continue;
            }
            $decoded = json_decode(file_get_contents($path), true);
            if (is_array($decoded)) {
                $content = $content === null ? $decoded : self::merge($content, $decoded);
            }
        }

        return $content;
    }

    public static function app(array $component, string $locale): ?array
    {
        $path = self::appPath($component, $locale);
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode(file_get_contents($path), true);

        return is_array($decoded) && isset($decoded[$locale]) && is_array($decoded[$locale]) ? $decoded[$locale] : null;
    }

    public static function appPath(array $component, string $locale): string
    {
        return config('app.public_folder') . "/lang/{$locale}/" . trim($component['location'], '/') . "/{$component['name']}.json";
    }

    public static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            $base[$key] = self::isMap($value) && isset($base[$key]) && self::isMap($base[$key])
                ? self::merge($base[$key], $value)
                : $value;
        }

        return $base;
    }

    public static function fill(array $content, array $defaults): array
    {
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $content)) {
                $content[$key] = $value;
            } elseif (self::isMap($value) && self::isMap($content[$key])) {
                $content[$key] = self::fill($content[$key], $value);
            }
        }

        return $content;
    }

    public static function flatten(array $content, string $prefix = ''): array
    {
        $flat = [];

        foreach ($content as $key => $value) {
            if (self::isMap($value)) {
                $flat += self::flatten($value, $prefix . $key . '.');
            } else {
                $flat[$prefix . $key] = $value;
            }
        }

        return $flat;
    }

    private static function set(array $content, string $path, mixed $value): array
    {
        $node = &$content;
        foreach (explode('.', $path) as $segment) {
            if (!isset($node[$segment]) || !is_array($node[$segment])) {
                $node[$segment] = [];
            }
            $node = &$node[$segment];
        }
        $node = $value;
        unset($node);

        return $content;
    }

    private static function isMap(mixed $value): bool
    {
        return is_array($value) && $value !== [] && !array_is_list($value);
    }

    private static function overrides(string $componentKey, string $locale)
    {
        if (!self::hasTable()) {
            return collect();
        }

        return LangOverride::where('component_key', $componentKey)->where('locale', $locale)->orderBy('id')->get();
    }

    private static function override(string $componentKey, string $locale, string $key): ?LangOverride
    {
        return LangOverride::where('component_key', $componentKey)->where('locale', $locale)->where('key', $key)->first();
    }
}
