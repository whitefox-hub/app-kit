<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Odenis\AppKit\AppKit;
use Odenis\AppKit\Lang\LangOverride;
use Odenis\AppKit\Menu\MenuRegistrar;
use Odenis\AppKit\Testing\AppSchema;
use Odenis\AppKit\Tests\Fixtures\FakeUninstall;

class PackageUninstallerTest extends TestCase
{
    use AppSchema;

    private const MIGRATION = '2026_01_01_000000_create_fake_items_table';

    private string $langDir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->createAppSchema();
        DB::table('users')->insert(['id' => 1, 'name' => 'Ana']);
        $this->app[Kernel::class]->registerCommand(new FakeUninstall());
        FakeUninstall::$warnings = [];

        $this->langDir = sys_get_temp_dir() . '/appkit-fake-' . uniqid();
        mkdir("{$this->langDir}/es", 0777, true);
        file_put_contents("{$this->langDir}/es/header.json", json_encode(['system_notifications' => ['fake_done' => 'Listo']]));
        AppKit::registerPackage('odenis/fake', $this->langDir);

        MenuRegistrar::register(
            [['key' => 'fake_screen', 'location' => 'modules/user', 'module' => 'User', 'after' => 'user_security', 'name' => 'fake_screen', 'roles' => ['Super Admin' => '*', 'User' => ['visualize']]]],
            [['key' => 'fake_widget', 'name' => 'fake_widget', 'location' => 'layouts']],
            ['fake_done' => ['subject' => 'Listo', 'description' => 'Listo', 'icon' => 'bi bi-x', 'color' => 'Blue']],
        );
        $view = DB::table('views')->join('components', 'components.id', '=', 'views.component_id')->where('components.key', 'fake_screen')->value('views.id');
        DB::table('config_views')->insert(['user_id' => 1, 'view_id' => $view, 'per_page' => 10]);
        DB::table('notification_sent')->insert(['version_id' => DB::table('notification_versions')->value('id'), 'to_user' => 1]);

        (require __DIR__ . '/Fixtures/migrations/' . self::MIGRATION . '.php')->up();
        DB::table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => 9]);
        foreach (['users/1/fake/a.pdf', 'users/2/fake/b.png'] as $path) {
            Storage::disk('local')->put($path, 'x');
            DB::table('fake_items')->insert(['file' => $path]);
        }

        LangOverride::create(['component_key' => 'header', 'locale' => 'es', 'key' => 'system_notifications.fake_done', 'value' => 'Hecho', 'base' => 'Listo']);
        LangOverride::create(['component_key' => 'header', 'locale' => 'es', 'key' => 'buttons.logout', 'value' => 'Chau', 'base' => 'Salir']);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->langDir));
        parent::tearDown();
    }

    private function packageRows(): array
    {
        return [
            'components' => DB::table('components')->whereIn('key', ['fake_screen', 'fake_widget'])->count(),
            'role_views' => DB::table('role_views')->count(),
            'role_view_actions' => DB::table('role_view_actions')->count(),
            'config_views' => DB::table('config_views')->count(),
            'notifications' => DB::table('notifications')->count(),
            'notification_sent' => DB::table('notification_sent')->count(),
            'overrides' => LangOverride::count(),
        ];
    }

    public function test_without_force_it_only_shows_what_it_would_delete(): void
    {
        FakeUninstall::$warnings = ['Algo sigue en curso.'];
        $before = $this->packageRows();

        $this->artisan('fake:uninstall')
            ->expectsOutputToContain('Algo sigue en curso.')
            ->expectsOutputToContain('No se borró nada')
            ->assertSuccessful();

        $this->assertSame($before, $this->packageRows());
        $this->assertTrue(Schema::hasTable('fake_items'));
    }

    public function test_with_files_someone_has_to_decide_what_happens_to_them(): void
    {
        $before = $this->packageRows();

        $this->artisan('fake:uninstall --force')->expectsOutputToContain('--delete-files o --keep-files')->assertFailed();
        $this->artisan('fake:uninstall --force --delete-files --keep-files')->assertFailed();

        $this->assertSame($before, $this->packageRows());
    }

    public function test_it_removes_what_the_package_put_in_the_app_and_keeps_the_files(): void
    {
        $this->artisan('fake:uninstall --force --keep-files')->expectsOutputToContain('users/{user}/fake')->assertSuccessful();

        $this->assertSame(
            ['components' => 0, 'role_views' => 0, 'role_view_actions' => 0, 'config_views' => 0, 'notifications' => 0, 'notification_sent' => 0, 'overrides' => 1],
            $this->packageRows(),
        );
        $this->assertSame('buttons.logout', LangOverride::sole()->key);
        $this->assertFalse(Schema::hasTable('fake_items'));
        $this->assertSame(0, DB::table('migrations')->where('migration', self::MIGRATION)->count());
        $this->assertSame(['home', 'user_security', 'user_contact'], $this->menu('User'));
        $this->assertSame([1, 2, 3], $this->orders('User'));
        Storage::disk('local')->assertExists('users/1/fake/a.pdf');
    }

    public function test_it_can_delete_the_files(): void
    {
        $this->artisan('fake:uninstall --force --delete-files')->assertSuccessful();

        Storage::disk('local')->assertMissing('users/1/fake/a.pdf');
        Storage::disk('local')->assertMissing('users/2/fake/b.png');
    }

    public function test_without_files_force_is_enough(): void
    {
        DB::table('fake_items')->update(['file' => null]);

        $this->artisan('fake:uninstall --force')->assertSuccessful();

        $this->assertFalse(Schema::hasTable('fake_items'));
    }
}
