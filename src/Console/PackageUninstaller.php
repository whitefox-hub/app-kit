<?php

namespace Odenis\AppKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Odenis\AppKit\Lang\LangFiles;

abstract class PackageUninstaller extends Command
{
    public const OPTIONS = '
        {--force : Borra; sin esto solo muestra qué borraría}
        {--delete-files : Borra también los archivos de los usuarios}
        {--keep-files : Deja los archivos en el disco}';

    abstract protected function packageName(): string;

    abstract protected function viewKeys(): array;

    abstract protected function notificationCodes(): array;

    abstract protected function tables(): array;

    abstract protected function migrationsPath(): string;

    protected function layoutKeys(): array
    {
        return [];
    }

    /** @return array{table: string, column: string, label: string, directory: string, where: string, delete: callable}|null */
    protected function files(): ?array
    {
        return null;
    }

    protected function warnings(): array
    {
        return [];
    }

    public function handle(): int
    {
        if ($this->option('delete-files') && $this->option('keep-files')) {
            $this->error('Elegir una sola: --delete-files o --keep-files.');

            return self::FAILURE;
        }

        $plan = $this->plan();
        $this->table(['Qué', 'Filas'], $plan['summary']);
        foreach ($this->warnings() as $warning) {
            $this->warn($warning);
        }

        if (!$this->option('force')) {
            $this->info('No se borró nada. Para borrarlo: --force, y --delete-files o --keep-files si hay archivos.');

            return self::SUCCESS;
        }

        $files = $this->files();
        if ($plan['files'] > 0 && !$this->option('delete-files') && !$this->option('keep-files')) {
            $this->error("Hay {$plan['files']} {$files['label']}: indicar --delete-files o --keep-files.");

            return self::FAILURE;
        }

        $paths = $this->option('delete-files') ? $this->filePaths() : collect();

        DB::transaction(function () use ($plan) {
            $this->deleteAppRows($plan);
            LangFiles::forgetPackage($this->packageName());
        });
        $this->dropTables();

        $paths->each(fn (string $path) => ($files['delete'])($path));

        if ($plan['files'] > 0 && $this->option('keep-files')) {
            $this->warn("Los archivos siguen en {$files['directory']} ({$files['where']}). Respaldarlos antes de que la aplicación purgue los archivos huérfanos.");
        }
        $this->info("Listo. Falta quitar la integración de la aplicación y correr `composer remove {$this->packageName()}`.");

        return self::SUCCESS;
    }

    private function plan(): array
    {
        $componentIds = $this->ids('components', fn ($q) => $q->whereIn('key', array_merge($this->viewKeys(), $this->layoutKeys())));
        $views = Schema::hasTable('views')
            ? DB::table('views')->whereIn('component_id', $componentIds)->get(['id', 'module_id', 'parent_id', 'order', 'deleted_at'])
            : collect();
        $viewIds = $views->pluck('id');
        $roleViewIds = $this->ids('role_views', fn ($q) => $q->whereIn('view_id', $viewIds));
        $notificationIds = $this->ids('notifications', fn ($q) => $q->whereIn('code', $this->notificationCodes()));
        $versionIds = $this->ids('notification_versions', fn ($q) => $q->whereIn('notification_id', $notificationIds));

        $files = $this->files();
        $fileCount = $files ? $this->count($files['table'], fn ($q) => $q->whereNotNull($files['column'])->where($files['column'], '!=', '')) : 0;

        $summary = [
            ['Pantallas (views)', $views->count()],
            ['Componentes', $componentIds->count()],
            ['Permisos de rol (role_views)', $roleViewIds->count()],
            ['Acciones de rol (role_view_actions)', $this->count('role_view_actions', fn ($q) => $q->whereIn('role_view_id', $roleViewIds))],
            ['Preferencias de vista (config_views)', $this->count('config_views', fn ($q) => $q->whereIn('view_id', $viewIds))],
            ['Plantillas de notificación', $notificationIds->count()],
            ['Versiones de notificación', $versionIds->count()],
            ['Notificaciones enviadas', $this->count('notification_sent', fn ($q) => $q->whereIn('version_id', $versionIds))],
            ['Textos editados desde el panel', LangFiles::forgetPackage($this->packageName(), dryRun: true)],
        ];
        foreach ($this->tables() as $table) {
            $summary[] = ["Tabla {$table}", $this->count($table)];
        }
        if ($files) {
            $summary[] = [ucfirst($files['label']), $fileCount];
        }

        return compact('componentIds', 'views', 'roleViewIds', 'notificationIds', 'versionIds', 'summary') + ['files' => $fileCount];
    }

    private function deleteAppRows(array $plan): void
    {
        $viewIds = $plan['views']->pluck('id');

        $this->delete('role_view_actions', fn ($q) => $q->whereIn('role_view_id', $plan['roleViewIds']));
        $this->delete('role_views', fn ($q) => $q->whereIn('id', $plan['roleViewIds']));
        $this->delete('config_views', fn ($q) => $q->whereIn('view_id', $viewIds));

        $plan['views']->whereNull('deleted_at')->sortByDesc('order')->each(function ($view) use ($viewIds) {
            DB::table('views')
                ->where('module_id', $view->module_id)
                ->when($view->parent_id, fn ($q) => $q->where('parent_id', $view->parent_id), fn ($q) => $q->whereNull('parent_id'))
                ->whereNull('deleted_at')
                ->whereNotIn('id', $viewIds)
                ->where('order', '>', $view->order)
                ->decrement('order');
        });
        $this->delete('views', fn ($q) => $q->whereIn('id', $viewIds));
        $this->delete('components', fn ($q) => $q->whereIn('id', $plan['componentIds']));

        $this->delete('notification_sent', fn ($q) => $q->whereIn('version_id', $plan['versionIds']));
        $this->delete('notification_versions', fn ($q) => $q->whereIn('id', $plan['versionIds']));
        $this->delete('notifications', fn ($q) => $q->whereIn('id', $plan['notificationIds']));
    }

    private function dropTables(): void
    {
        $repository = app('migrator')->getRepository();
        $files = glob(rtrim($this->migrationsPath(), '/') . '/*.php') ?: [];
        rsort($files);

        foreach ($files as $file) {
            (require $file)->down();
            if ($repository->repositoryExists()) {
                $repository->delete((object) ['migration' => basename($file, '.php')]);
            }
        }
    }

    private function filePaths(): Collection
    {
        $files = $this->files();

        return $files && Schema::hasTable($files['table'])
            ? DB::table($files['table'])->whereNotNull($files['column'])->where($files['column'], '!=', '')->pluck($files['column'])
            : collect();
    }

    private function ids(string $table, \Closure $where): Collection
    {
        return Schema::hasTable($table) ? $where(DB::table($table))->pluck('id') : collect();
    }

    private function count(string $table, ?\Closure $where = null): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }
        $query = DB::table($table);

        return ($where ? $where($query) : $query)->count();
    }

    private function delete(string $table, \Closure $where): void
    {
        if (Schema::hasTable($table)) {
            $where(DB::table($table))->delete();
        }
    }
}
