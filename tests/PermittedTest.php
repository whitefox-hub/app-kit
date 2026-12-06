<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Odenis\AppKit\AppKitServiceProvider;
use Odenis\AppKit\Http\Middleware\Permitted;
use Odenis\AppKit\Menu\MenuRegistrar;
use Odenis\AppKit\Testing\AppSchema;
use Odenis\AppKit\Tests\Fixtures\AppUser;

class PermittedTest extends TestCase
{
    use AppSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAppSchema();
        MenuRegistrar::register([
            ['key' => 'admin_users_roles', 'location' => 'x', 'module' => 'Users', 'name' => 'roles', 'roles' => ['Admin' => ['visualize']]],
        ]);
        Route::get('/roles', fn () => 'ok')->middleware('permitted:admin_users_roles,visualize');
        Route::delete('/roles', fn () => 'ok')->middleware('permitted:admin_users_roles,destroy');
        Route::post('/any', fn () => 'ok')->middleware('permitted:null,visualize');
        Route::get('/no-action', fn () => 'ok')->middleware('permitted:admin_users_roles');
    }

    private function user(string $role): AppUser
    {
        return AppUser::create(['name' => $role, 'role_id' => DB::table('roles')->where('name', $role)->value('id')]);
    }

    public function test_it_lets_through_only_the_actions_of_the_role(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->get('/roles')->assertOk();
        $this->actingAs($admin)->delete('/roles')->assertForbidden()->assertJson(['error' => 'Insufficient permissions', 'code' => 'ACCESS_DENIED']);
        $this->actingAs($this->user('User'))->get('/roles')->assertForbidden();
        $this->actingAs($this->user('Super Admin'))->delete('/roles')->assertOk();
    }

    public function test_the_screen_can_come_in_the_request(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->postJson('/any', ['params' => ['component' => 'admin_users_roles']])->assertOk();
        $this->actingAs($admin)->postJson('/any', ['params' => ['component' => 'admin_security_roles']])->assertForbidden();
        $this->actingAs($admin)->postJson('/any')->assertForbidden()->assertJson(['error' => 'Component key not provided']);
    }

    public function test_without_a_user_or_an_action_it_denies(): void
    {
        $this->get('/roles')->assertForbidden()->assertJson(['error' => 'User not authenticated']);
        $this->actingAs($this->user('Admin'))->get('/no-action')->assertForbidden()->assertJson(['error' => 'Action not specified']);
    }

    public function test_the_app_keeps_its_own_permitted_middleware(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('permitted', 'App\\Http\\Middleware\\ValidateActionRole');

        (new AppKitServiceProvider($this->app))->boot();

        $this->assertSame('App\\Http\\Middleware\\ValidateActionRole', $router->getMiddleware()['permitted']);
    }

    public function test_without_one_from_the_app_it_registers_its_own(): void
    {
        $this->assertSame(Permitted::class, $this->app['router']->getMiddleware()['permitted']);
    }
}
