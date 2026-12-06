<?php

namespace Odenis\AppKit\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PermissionCache
{
    public const TTL = 300;

    public static function key(int $userId, int $roleId): string
    {
        return "user_permissions:{$userId}:{$roleId}:v".self::version($roleId);
    }

    public static function version(int $roleId): int
    {
        return (int) Cache::get(self::versionKey($roleId), 0);
    }

    private static function versionKey(int $roleId): string
    {
        return "role_version:{$roleId}";
    }

    public static function forgetUser(int $userId, int $roleId): void
    {
        Cache::forget(self::key($userId, $roleId));
    }

    public static function forgetRole(int $roleId): void
    {
        Cache::increment(self::versionKey($roleId));
    }

    /**
     * @param  iterable<int|string>  $roleIds
     */
    public static function forgetRoles(iterable $roleIds): void
    {
        foreach (array_unique(array_map('intval', iterator_to_array($roleIds, false))) as $roleId) {
            self::forgetRole($roleId);
        }
    }

    /**
     * @param  iterable<int|string>  $roleIds
     */
    public static function forgetRolesAfterCommit(iterable $roleIds): void
    {
        $ids = array_unique(array_map('intval', iterator_to_array($roleIds, false)));

        if ($ids === []) {
            return;
        }

        DB::afterCommit(fn () => self::forgetRoles($ids));
    }

    public static function forgetRoleAfterCommit(?int $roleId): void
    {
        if ($roleId !== null) {
            self::forgetRolesAfterCommit([$roleId]);
        }
    }

    /**
     * @return list<int>
     */
    public static function rolesReachingModule(int $moduleId): array
    {
        return DB::table('role_modules')
            ->where('module_id', $moduleId)
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    public static function rolesReachingView(int $viewId): array
    {
        return DB::table('role_views')
            ->join('role_modules', 'role_modules.id', '=', 'role_views.role_module_id')
            ->where('role_views.view_id', $viewId)
            ->pluck('role_modules.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    public static function rolesReachingAction(int $actionId): array
    {
        return DB::table('role_view_actions')
            ->join('role_views', 'role_views.id', '=', 'role_view_actions.role_view_id')
            ->join('role_modules', 'role_modules.id', '=', 'role_views.role_module_id')
            ->where('role_view_actions.action_id', $actionId)
            ->pluck('role_modules.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function roleOfRoleModule(?int $roleModuleId): ?int
    {
        if ($roleModuleId === null) {
            return null;
        }

        $roleId = DB::table('role_modules')->where('id', $roleModuleId)->value('role_id');

        return $roleId === null ? null : (int) $roleId;
    }
}
