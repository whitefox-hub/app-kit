<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Support\Facades\DB;
use Odenis\AppKit\Menu\MenuRegistrar;
use Odenis\AppKit\Security\PermissionCache;
use Odenis\AppKit\Security\UserPermissions;
use Odenis\AppKit\Testing\AppSchema;
use Odenis\AppKit\Tests\Fixtures\AppUser;

class UserPermissionsTest extends TestCase
{
    use AppSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAppSchema();
        MenuRegistrar::register([
            ['key' => 'admin_users_roles', 'location' => 'x', 'module' => 'Users', 'name' => 'roles',
                'roles' => ['Admin' => ['visualize', 'edit']]],
            ['key' => 'user_documentation', 'location' => 'x', 'module' => 'User', 'name' => 'documentation',
                'roles' => ['User' => ['visualize']]],
        ]);
    }

    private function user(string $role): AppUser
    {
        return AppUser::create(['name' => $role, 'role_id' => DB::table('roles')->where('name', $role)->value('id')]);
    }

    public function test_a_user_can_exactly_the_actions_of_their_role(): void
    {
        $admin = $this->user('Admin');

        $this->assertTrue(UserPermissions::can($admin, 'admin_users_roles'));
        $this->assertTrue(UserPermissions::can($admin, 'admin_users_roles', 'edit'));
        $this->assertFalse(UserPermissions::can($admin, 'admin_users_roles', 'destroy'));
        $this->assertFalse(UserPermissions::can($admin, 'user_documentation'));
        $this->assertSame(['admin_users_roles' => ['visualize' => true, 'edit' => true]], UserPermissions::for($admin));
    }

    public function test_the_super_admin_can_everything_and_nobody_without_a_user_can_anything(): void
    {
        $this->assertTrue(UserPermissions::can($this->user('Super Admin'), 'anything', 'destroy'));
        $this->assertFalse(UserPermissions::can(null, 'admin_users_roles'));
    }

    public function test_inactive_or_deleted_pieces_grant_nothing(): void
    {
        $user = $this->user('User');
        $this->assertTrue(UserPermissions::can($user, 'user_documentation'));

        $cases = [
            fn () => DB::table('views')->where('name', 'documentation')->update(['status' => 0]),
            fn () => DB::table('views')->where('name', 'documentation')->update(['deleted_at' => now()]),
            fn () => DB::table('components')->where('key', 'user_documentation')->update(['deleted_at' => now()]),
            fn () => DB::table('modules')->where('name', 'User')->update(['status' => 0]),
            fn () => DB::table('actions')->where('name', 'visualize')->update(['status' => 0]),
            fn () => DB::table('role_views')->update(['status' => 0]),
            fn () => DB::table('roles')->where('name', 'User')->update(['status' => 0]),
        ];
        foreach ($cases as $i => $break) {
            DB::beginTransaction();
            $break();
            PermissionCache::forgetRole((int) $user->role_id);
            $this->assertFalse(UserPermissions::can($user, 'user_documentation'), "case {$i}");
            DB::rollBack();
        }
    }

    public function test_permissions_are_cached_until_the_role_changes(): void
    {
        $user = $this->user('User');
        $this->assertTrue(UserPermissions::can($user, 'user_documentation'));

        DB::table('role_view_actions')->delete();
        $this->assertTrue(UserPermissions::can($user, 'user_documentation'));

        PermissionCache::forgetRole((int) $user->role_id);
        $this->assertFalse(UserPermissions::can($user, 'user_documentation'));
    }

    public function test_it_lists_the_active_roles_with_an_action_on_a_screen(): void
    {
        $this->assertSame(['Super Admin', 'Admin'], UserPermissions::rolesWith('admin_users_roles', 'edit'));
        $this->assertSame(['Super Admin', 'User'], UserPermissions::rolesWith('user_documentation'));
        $this->assertSame(['Super Admin'], UserPermissions::rolesWith('admin_users_roles', 'destroy'));

        DB::table('roles')->where('name', 'Admin')->update(['status' => 0]);
        $this->assertSame(['Super Admin'], UserPermissions::rolesWith('admin_users_roles', 'edit'));
    }
}
