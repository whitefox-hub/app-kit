<?php

namespace Odenis\AppKit\Testing;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait AppSchema
{
    protected function createAppSchema(array $screens = ['home' => 'User', 'user_security' => 'User', 'user_contact' => 'User', 'admin_users_menu' => 'Users', 'admin_users_users' => 'Users']): void
    {
        $audit = function (Blueprint $t) {
            $t->string('created_by', 12)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
            $t->softDeletes();
        };
        Schema::create('modules', function (Blueprint $t) use ($audit) { $t->id(); $t->string('name'); $audit($t); });
        Schema::create('components', function (Blueprint $t) use ($audit) { $t->id(); $t->string('key'); $t->string('name'); $t->string('location'); $audit($t); });
        Schema::create('views', function (Blueprint $t) use ($audit) {
            $t->id(); $t->foreignId('component_id')->constrained('components'); $t->foreignId('module_id'); $t->foreignId('parent_id')->nullable();
            $t->string('name'); $t->string('description')->nullable(); $t->string('icon')->nullable();
            $t->tinyInteger('in_sidebar')->default(0); $t->unsignedSmallInteger('order'); $t->boolean('with_subviews')->default(false);
            $t->tinyInteger('status')->default(0); $audit($t);
        });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('actions', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('role_modules', function (Blueprint $t) { $t->id(); $t->foreignId('role_id'); $t->foreignId('module_id'); });
        Schema::create('role_views', function (Blueprint $t) {
            $t->id(); $t->foreignId('role_module_id'); $t->foreignId('view_id')->constrained('views'); $t->tinyInteger('status')->default(0);
            $t->string('created_by', 12)->nullable(); $t->timestamp('created_at')->nullable();
        });
        Schema::create('role_view_actions', function (Blueprint $t) { $t->id(); $t->foreignId('role_view_id')->constrained('role_views'); $t->foreignId('action_id'); $t->timestamp('created_at')->nullable(); });
        Schema::create('config_views', function (Blueprint $t) { $t->id(); $t->foreignId('user_id'); $t->foreignId('view_id')->constrained('views'); $t->tinyInteger('per_page'); });
        Schema::create('icons', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('colors', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->string('code')->unique(); $t->boolean('system')->default(false); $t->string('type');
            $t->string('subject'); $t->string('description')->nullable(); $t->text('content_html')->nullable();
            $t->foreignId('color_id')->nullable(); $t->foreignId('icon_id')->nullable(); $t->tinyInteger('status')->default(0);
            $t->string('created_by', 12)->nullable(); $t->timestamp('created_at')->nullable(); $t->timestamp('updated_at')->nullable();
        });
        Schema::create('notification_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('notification_id')->constrained('notifications'); $t->string('type'); $t->string('subject'); $t->string('description')->nullable();
            $t->text('content_html')->nullable(); $t->foreignId('color_id')->nullable(); $t->foreignId('icon_id')->nullable();
            $t->string('created_by', 12)->nullable();
        });
        Schema::create('notification_sent', function (Blueprint $t) {
            $t->id(); $t->foreignId('version_id')->constrained('notification_versions'); $t->foreignId('to_user'); $t->string('link')->nullable();
        });

        $user = DB::table('modules')->insertGetId(['name' => 'User']);
        $users = DB::table('modules')->insertGetId(['name' => 'Users']);
        $modules = ['User' => $user, 'Users' => $users];
        foreach ($screens as $key => $moduleName) {
            $module = $modules[$moduleName];
            $component = DB::table('components')->insertGetId(['key' => $key, 'name' => $key, 'location' => 'x']);
            $order = DB::table('views')->where('module_id', $module)->count() + 1;
            DB::table('views')->insert(['component_id' => $component, 'module_id' => $module, 'name' => $key, 'order' => $order, 'status' => 1]);
        }
        foreach (['Super Admin', 'Admin', 'User'] as $role) {
            $roleId = DB::table('roles')->insertGetId(['name' => $role]);
            DB::table('role_modules')->insert(['role_id' => $roleId, 'module_id' => $user]);
            if ($role !== 'User') {
                DB::table('role_modules')->insert(['role_id' => $roleId, 'module_id' => $users]);
            }
        }
        foreach (['create', 'visualize', 'edit', 'destroy', 'config_json'] as $action) {
            DB::table('actions')->insert(['name' => $action]);
        }
        foreach (['Green', 'Red', 'Blue'] as $color) {
            DB::table('colors')->insert(['name' => $color]);
        }
    }

    /** Pantallas de un módulo en orden. */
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
