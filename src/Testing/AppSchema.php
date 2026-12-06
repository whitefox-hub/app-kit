<?php

namespace Odenis\AppKit\Testing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait AppSchema
{
    protected function createAppSchema(array $screens = ['home' => 'User', 'user_security' => 'User', 'user_contact' => 'User', 'admin_users_menu' => 'Users', 'admin_users_users' => 'Users']): void
    {
        if (!Schema::hasTable('modules')) {
            $migrator = $this->app['migrator'];
            if (!$migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }
            $migrator->run([dirname(__DIR__, 2) . '/database/migrations']);
        }

        $seed = ['status' => 1, 'created_by' => 'seed'];

        $modules = [];
        foreach (['User', 'Users'] as $order => $name) {
            $modules[$name] = DB::table('modules')->insertGetId(['name' => $name, 'location' => 'x', 'position' => 'top', 'order' => $order + 1] + $seed);
        }
        foreach ($screens as $key => $moduleName) {
            $module = $modules[$moduleName];
            $component = DB::table('components')->insertGetId(['key' => $key, 'name' => $key, 'location' => 'x', 'created_by' => 'seed']);
            $order = DB::table('views')->where('module_id', $module)->count() + 1;
            DB::table('views')->insert(['component_id' => $component, 'module_id' => $module, 'name' => $key, 'order' => $order] + $seed);
        }
        foreach (['Super Admin', 'Admin', 'User'] as $index => $role) {
            DB::table('roles')->insert(['id' => $index + 1, 'name' => $role] + $seed);
            DB::table('role_modules')->insert(['role_id' => $index + 1, 'module_id' => $modules['User']] + $seed);
            if ($role !== 'User') {
                DB::table('role_modules')->insert(['role_id' => $index + 1, 'module_id' => $modules['Users']] + $seed);
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('roles', 'id'), (SELECT MAX(id) FROM roles))");
        }
        foreach (['create', 'visualize', 'edit', 'destroy', 'config_json'] as $action) {
            DB::table('actions')->insert(['name' => $action] + $seed);
        }
        foreach (['Green', 'Red', 'Blue'] as $color) {
            DB::table('colors')->insert(['name' => $color] + $seed);
        }
    }

    protected function menu(string $module): array
    {
        return DB::table('views')->join('components', 'components.id', '=', 'views.component_id')
            ->join('modules', 'modules.id', '=', 'views.module_id')
            ->where('modules.name', $module)->orderBy('views.order')->pluck('components.key')->all();
    }

    protected function orders(string $module): array
    {
        return DB::table('views')->join('modules', 'modules.id', '=', 'views.module_id')
            ->where('modules.name', $module)->orderBy('views.order')->pluck('views.order')->map(fn ($o) => (int) $o)->all();
    }
}
