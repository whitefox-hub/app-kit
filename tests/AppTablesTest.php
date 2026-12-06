<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AppTablesTest extends TestCase
{
    private const TABLES = [
        'colors', 'icons', 'modules', 'components', 'views', 'roles', 'actions', 'role_modules', 'role_views',
        'role_view_actions', 'notifications', 'notification_versions', 'notification_sent', 'config_views',
    ];

    public function test_the_migrations_create_the_common_tables_of_the_apps(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_an_app_migration_with_the_same_name_replaces_the_one_of_app_kit(): void
    {
        $dir = sys_get_temp_dir() . '/appkit-app-' . uniqid();
        mkdir($dir);
        copy(dirname(__DIR__) . '/database/migrations/0003_03_00_000000_create_roles_table.php', "{$dir}/0003_03_00_000000_create_roles_table.php");

        $files = $this->app['migrator']->getMigrationFiles(array_merge($this->app['migrator']->paths(), [$dir]));

        $this->assertSame("{$dir}/0003_03_00_000000_create_roles_table.php", $files['0003_03_00_000000_create_roles_table']);
        $this->assertSame(count(array_unique(array_keys($files))), count($files));
        exec('rm -rf ' . escapeshellarg($dir));
    }

    public function test_already_ran_migrations_are_not_pending(): void
    {
        $ran = DB::table('migrations')->pluck('migration')->all();

        foreach (glob(dirname(__DIR__) . '/database/migrations/*.php') as $file) {
            $this->assertContains(basename($file, '.php'), $ran);
        }
    }
}
