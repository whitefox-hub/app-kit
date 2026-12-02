<?php

namespace Odenis\AppKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Odenis\AppKit\Lang\LangFiles;
use Odenis\AppKit\Lang\LangOverride;
use Symfony\Component\Process\Process;

class LangImportOverrides extends Command
{
    protected $signature = 'lang:import-overrides
        {--force : Crea los overrides y deja los archivos como en git; sin esto solo muestra qué haría}
        {--base= : Carpeta lang/ tal como está en git, si el contenedor no tiene el repositorio (p. ej. extraída con git archive)}';

    protected $description = 'Convierte en overrides los textos editados en los archivos de idioma del servidor (lo que difiere de git HEAD) y deja los archivos como en git.';

    public function handle(): int
    {
        $base = $this->option('base');
        if ($base !== null && !is_dir($base)) {
            $this->error("No existe la carpeta {$base}.");

            return self::FAILURE;
        }
        $root = $base === null ? $this->gitRoot() : null;
        if ($base === null && $root === null) {
            $this->error('No hay repositorio git a la vista (p. ej. un contenedor que solo monta Backend/). Extraer en el host la carpeta lang como está en git y pasarla con --base, p. ej.: git archive HEAD Backend/public/lang | tar -x -C Backend/storage/app && php artisan lang:import-overrides --base=storage/app/Backend/public/lang');

            return self::FAILURE;
        }
        $langRoot = config('app.public_folder') . '/lang';

        $changes = [];
        $files = [];
        $components = DB::table('components')->whereNull('deleted_at')->orderBy('key')->get(['key', 'location', 'name']);

        foreach ($components as $row) {
            $component = (array) $row;
            foreach (config('app.available_locales', ['es', 'en', 'pt']) as $locale) {
                $path = LangFiles::appPath($component, $locale);
                if (!is_file($path)) {
                    continue;
                }
                $relative = ltrim(substr($path, strlen($langRoot)), '/');
                $head = $base !== null ? $this->baseContent($base, $relative) : $this->headContent($root, $this->repoPath($root, $path));
                if ($head === null) {
                    continue;
                }
                $disk = json_decode(file_get_contents($path), true)[$locale] ?? null;
                $before = $head[$locale] ?? null;
                if (!is_array($disk) || !is_array($before)) {
                    continue;
                }

                $package = LangFiles::package($component['key'], $locale) ?? [];
                $underlying = LangFiles::flatten(LangFiles::fill($before, $package));
                $edited = LangFiles::flatten($disk);

                foreach ($edited as $key => $value) {
                    if (array_key_exists($key, $underlying) && $underlying[$key] !== $value) {
                        $changes[] = ['component' => $component['key'], 'locale' => $locale, 'key' => $key, 'value' => $value, 'base' => $underlying[$key]];
                        $files[$relative] = true;
                    }
                }
            }
        }

        if ($changes === []) {
            $this->info('Los archivos de idioma están como en git: no hay nada que importar.');

            return self::SUCCESS;
        }

        $this->table(['Idioma', 'Pantalla', 'Clave', 'En git', 'Editado'], array_map(
            fn ($c) => [$c['locale'], $c['component'], $c['key'], $this->show($c['base']), $this->show($c['value'])],
            $changes,
        ));

        if (!$this->option('force')) {
            $this->info('No se cambió nada. Con --force se crean los overrides y los archivos vuelven a como están en git.');

            return self::SUCCESS;
        }

        foreach ($changes as $change) {
            LangOverride::updateOrCreate(
                ['component_key' => $change['component'], 'locale' => $change['locale'], 'key' => $change['key']],
                ['value' => $change['value'], 'base' => $change['base']],
            );
        }
        foreach (array_keys($files) as $relative) {
            $base !== null
                ? copy(rtrim($base, '/') . '/' . $relative, "{$langRoot}/{$relative}")
                : $this->git($root, ['checkout', 'HEAD', '--', $this->repoPath($root, "{$langRoot}/{$relative}")])->mustRun();
        }

        $this->info(count($changes) . ' overrides importados; ' . count($files) . ' archivos vuelven a como están en git.');

        return self::SUCCESS;
    }

    private function gitRoot(): ?string
    {
        $folder = config('app.public_folder');
        if (!$folder || !is_dir($folder)) {
            return null;
        }
        $process = $this->git($folder, ['rev-parse', '--show-toplevel']);
        $process->run();

        return $process->isSuccessful() ? realpath(trim($process->getOutput())) : null;
    }

    private function git(string $cwd, array $args): Process
    {
        return new Process(array_merge(['git', '-c', 'safe.directory=*'], $args), $cwd);
    }

    private function repoPath(string $root, string $path): string
    {
        return ltrim(substr(realpath($path) ?: $path, strlen($root)), '/');
    }

    private function headContent(string $root, string $relative): ?array
    {
        $process = $this->git($root, ['show', "HEAD:{$relative}"]);
        $process->run();

        return $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
    }

    private function baseContent(string $base, string $relative): ?array
    {
        $path = rtrim($base, '/') . '/' . $relative;

        return is_file($path) ? json_decode(file_get_contents($path), true) : null;
    }

    private function show(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
