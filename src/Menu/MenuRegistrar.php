<?php

namespace Odenis\AppKit\Menu;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MenuRegistrar
{
    public static function register(array $views = [], array $layouts = [], array $notifications = []): void
    {
        foreach ($layouts as $layout) {
            self::component($layout);
        }
        foreach ($views as $view) {
            self::view($view);
        }
        self::notifications($notifications);
    }

    public static function component(array $component): int
    {
        return DB::table('components')->where('key', $component['key'])->whereNull('deleted_at')->value('id')
            ?? DB::table('components')->insertGetId([
                'key' => $component['key'], 'name' => $component['name'], 'location' => $component['location'],
                'created_by' => 'seed', 'created_at' => now(),
            ]);
    }

    public static function view(array $view): void
    {
        $moduleId = DB::table('modules')->where('name', $view['module'])->whereNull('deleted_at')->value('id');
        if (!$moduleId) {
            return;
        }
        $now = now();
        $componentId = self::component($view);

        $viewId = DB::table('views')->where('component_id', $componentId)->whereNull('deleted_at')->value('id');
        if (!$viewId) {
            $siblings = fn () => DB::table('views')->where('module_id', $moduleId)->whereNull('parent_id')->whereNull('deleted_at');
            $afterComponent = ($view['after'] ?? null) ? DB::table('components')->where('key', $view['after'])->whereNull('deleted_at')->value('id') : null;
            $after = ($afterComponent ? $siblings()->where('component_id', $afterComponent)->value('order') : null)
                ?? (int) $siblings()->max('order');
            $siblings()->where('order', '>', $after)->increment('order');

            $viewId = DB::table('views')->insertGetId([
                'component_id' => $componentId, 'module_id' => $moduleId, 'parent_id' => null,
                'name' => $view['name'], 'description' => $view['description'] ?? null, 'icon' => $view['icon'] ?? null,
                'in_sidebar' => (int) ($view['in_sidebar'] ?? false), 'order' => $after + 1, 'with_subviews' => false,
                'status' => 1, 'created_by' => 'seed', 'created_at' => $now,
            ]);
        }

        $actions = DB::table('actions')->pluck('id', 'name');
        $roles = DB::table('roles')->pluck('id', 'name');
        foreach ($view['roles'] ?? [] as $roleName => $actionNames) {
            $roleId = $roles[$roleName] ?? null;
            $roleModuleId = $roleId
                ? DB::table('role_modules')->where('role_id', $roleId)->where('module_id', $moduleId)->value('id')
                : null;
            if (!$roleModuleId) {
                continue;
            }

            $roleViewId = DB::table('role_views')->where('role_module_id', $roleModuleId)->where('view_id', $viewId)->value('id')
                ?? DB::table('role_views')->insertGetId([
                    'role_module_id' => $roleModuleId, 'view_id' => $viewId, 'status' => 1,
                    'created_by' => 'seed', 'created_at' => $now,
                ]);

            $names = $actionNames === '*' ? $actions->keys()->all() : (array) $actionNames;
            foreach ($names as $actionName) {
                $actionId = $actions[$actionName] ?? null;
                if ($actionId && !DB::table('role_view_actions')->where('role_view_id', $roleViewId)->where('action_id', $actionId)->exists()) {
                    DB::table('role_view_actions')->insert(['role_view_id' => $roleViewId, 'action_id' => $actionId, 'created_at' => $now]);
                }
            }
        }
    }

    public static function notifications(array $notifications): void
    {
        if ($notifications === [] || !Schema::hasTable('notifications')) {
            return;
        }
        $now = now();

        foreach ($notifications as $code => $data) {
            $fields = [
                'type' => 'app',
                'subject' => $data['subject'],
                'description' => $data['description'],
                'content_html' => null,
                'color_id' => DB::table('colors')->where('name', $data['color'])->value('id'),
                'icon_id' => DB::table('icons')->where('name', $data['icon'])->value('id'),
            ];

            DB::table('notifications')->updateOrInsert(
                ['code' => $code],
                array_merge($fields, ['system' => 1, 'status' => 1, 'created_by' => 'seed', 'updated_at' => $now])
            );
            $notificationId = DB::table('notifications')->where('code', $code)->value('id');

            if (Schema::hasTable('notification_versions')) {
                DB::table('notification_versions')->updateOrInsert(
                    ['notification_id' => $notificationId],
                    array_merge($fields, ['created_by' => 'seed'])
                );
            }
        }
    }
}
