<?php

namespace Odenis\AppKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Odenis\AppKit\Lang\LangFiles;

class LangConflicts extends Command
{
    private const KEEP = 'Mantener el editado';
    private const TAKE = 'Tomar el nuevo';
    private const LATER = 'Decidir después';

    protected $signature = 'lang:conflicts
        {--list : Solo lista los conflictos; termina con error si hay alguno (igual sin terminal interactiva)}';

    protected $description = 'Textos editados desde el panel que después cambiaron debajo (en un paquete o en los archivos de la aplicación): para cada uno, mantener el editado o tomar el nuevo.';

    public function handle(): int
    {
        $found = $this->conflicts();

        if ($found === []) {
            $this->info('No hay conflictos.');

            return self::SUCCESS;
        }

        $this->warn(count($found) . ' textos editados desde el panel cambiaron debajo.');

        if ($this->option('list') || !$this->input->isInteractive()) {
            $this->table(
                ['Idioma', 'Pantalla', 'Clave', 'Antes', 'Ahora', 'Editado'],
                array_map(fn ($c) => [$c['locale'], $c['component']['key'], $c['key'], $this->show($c['base']), $this->current($c), $this->show($c['app'])], $found),
            );

            return self::FAILURE;
        }

        $pending = 0;
        foreach ($found as $conflict) {
            $this->newLine();
            $this->line("<comment>{$conflict['locale']} · {$conflict['component']['key']} · {$conflict['key']}</comment>");
            $this->line('  Antes:    ' . $this->show($conflict['base']));
            $this->line('  Ahora:    ' . $this->current($conflict));
            $this->line('  Editado:  ' . $this->show($conflict['app']));

            $choice = $this->choice('¿Qué texto queda?', [self::KEEP, self::TAKE, self::LATER], 2);

            match ($choice) {
                self::KEEP => LangFiles::keepApp($conflict['component'], $conflict['locale'], $conflict['key']),
                self::TAKE => LangFiles::takeUnderlying($conflict['component'], $conflict['locale'], $conflict['key']),
                default => $pending++,
            };
        }

        $this->newLine();
        $pending > 0 ? $this->warn("{$pending} quedan pendientes.") : $this->info('Listo.');

        return self::SUCCESS;
    }

    private function conflicts(): array
    {
        $found = [];
        $components = DB::table('components')->whereNull('deleted_at')->orderBy('key')->get(['key', 'location', 'name']);

        foreach ($components as $row) {
            $component = (array) $row;
            foreach (config('app.available_locales', ['es', 'en', 'pt']) as $locale) {
                foreach (LangFiles::conflicts($component, $locale) as $conflict) {
                    $found[] = $conflict + ['component' => $component, 'locale' => $locale];
                }
            }
        }

        return $found;
    }

    private function current(array $conflict): string
    {
        return $conflict['removed'] ? '(la clave ya no existe)' : $this->show($conflict['current']);
    }

    private function show(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
