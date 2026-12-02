<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Support\Facades\DB;
use Odenis\AppKit\Menu\MenuRegistrar;
use Odenis\AppKit\Testing\AppSchema;

class MenuRegistrarTest extends TestCase
{
    use AppSchema;

    private const VIEWS = [
        ['key' => 'user_documentation', 'location' => 'modules/user', 'module' => 'User', 'after' => 'user_security', 'name' => 'user_documentation', 'description' => 'Docs', 'icon' => 'bi bi-x', 'in_sidebar' => false,
            'roles' => ['Super Admin' => '*', 'User' => ['visualize', 'edit'], 'Ghost' => ['visualize']]],
        ['key' => 'admin_users_contacts', 'location' => 'modules/admin/users', 'module' => 'Users', 'after' => null, 'name' => 'contacts', 'in_sidebar' => true,
            'roles' => ['Admin' => ['visualize']]],
        ['key' => 'orphan', 'location' => 'x', 'module' => 'Missing', 'name' => 'orphan'],
    ];
    private const NOTIFICATIONS = ['contact_added' => ['subject' => 'Nuevo', 'description' => 'Contacto', 'icon' => 'bi bi-info', 'color' => 'Blue']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAppSchema();
    }

    private function actions(string $role, string $key): array
    {
        return DB::table('role_view_actions')
            ->join('role_views', 'role_views.id', '=', 'role_view_actions.role_view_id')
            ->join('role_modules', 'role_modules.id', '=', 'role_views.role_module_id')
            ->join('roles', 'roles.id', '=', 'role_modules.role_id')
            ->join('views', 'views.id', '=', 'role_views.view_id')
            ->join('components', 'components.id', '=', 'views.component_id')
            ->join('actions', 'actions.id', '=', 'role_view_actions.action_id')
            ->where('roles.name', $role)->where('components.key', $key)
            ->orderBy('actions.id')->pluck('actions.name')->all();
    }

    public function test_screens_go_after_the_one_asked_for_or_at_the_end_with_their_permissions(): void
    {
        MenuRegistrar::register(self::VIEWS, [['key' => 'chat_widget', 'name' => 'chat_widget', 'location' => 'layouts']], self::NOTIFICATIONS);

        $this->assertSame(['home', 'user_security', 'user_documentation', 'user_contact'], $this->menu('User'));
        $this->assertSame([1, 2, 3, 4], $this->orders('User'));
        $this->assertSame(['admin_users_menu', 'admin_users_users', 'admin_users_contacts'], $this->menu('Users'));
        $this->assertSame(['create', 'visualize', 'edit', 'destroy', 'config_json'], $this->actions('Super Admin', 'user_documentation'));
        $this->assertSame(['visualize', 'edit'], $this->actions('User', 'user_documentation'));
        $this->assertSame(['visualize'], $this->actions('Admin', 'admin_users_contacts'));
        $this->assertSame(0, DB::table('components')->where('key', 'orphan')->count());
        $this->assertSame('layouts', DB::table('components')->where('key', 'chat_widget')->value('location'));
        $this->assertSame(DB::table('colors')->where('name', 'Blue')->value('id'), DB::table('notifications')->where('code', 'contact_added')->value('color_id'));
    }

    public function test_it_can_run_again_without_duplicating_anything(): void
    {
        MenuRegistrar::register(self::VIEWS, [], self::NOTIFICATIONS);
        $counts = fn () => collect(['components', 'views', 'role_views', 'role_view_actions', 'notifications', 'notification_versions'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
        $before = $counts();

        MenuRegistrar::register(self::VIEWS, [], self::NOTIFICATIONS);

        $this->assertSame($before, $counts());
    }
}
