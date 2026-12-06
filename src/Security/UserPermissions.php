<?php

namespace Odenis\AppKit\Security;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class UserPermissions
{
    public const SUPER_ADMIN_ROLE_ID = 1;

    public static function can(?Authenticatable $user, string $componentKey, string $action = 'visualize'): bool
    {
        if (!$user) {
            return false;
        }

        if ((int) $user->role_id === self::SUPER_ADMIN_ROLE_ID) {
            return true;
        }

        return (self::for($user)[$componentKey][$action] ?? false) === true;
    }

    /** @return array<string, array<string, true>> */
    public static function for(Authenticatable $user): array
    {
        $roleId = (int) $user->role_id;

        return Cache::remember(
            PermissionCache::key((int) $user->getAuthIdentifier(), $roleId),
            PermissionCache::TTL,
            fn () => self::activeRoles()->where('id', $roleId)->exists() ? self::forRole($roleId) : [],
        );
    }

    /** @return list<string> */
    public static function rolesWith(string $componentKey, string $action = 'visualize'): array
    {
        return self::activeRoles()->orderBy('id')->get(['id', 'name'])
            ->filter(fn ($role) => (int) $role->id === self::SUPER_ADMIN_ROLE_ID
                || (self::forRole((int) $role->id)[$componentKey][$action] ?? false) === true)
            ->pluck('name')->values()->all();
    }

    private static function activeRoles()
    {
        return DB::table('roles')->where('status', 1)->whereNull('deleted_at');
    }

    /** @return array<string, array<string, true>> */
    private static function forRole(int $roleId): array
    {
        $rows = DB::table('role_modules')
            ->join('modules', fn ($join) => $join->on('modules.id', '=', 'role_modules.module_id')
                ->where('modules.status', 1)->whereNull('modules.deleted_at'))
            ->join('role_views', fn ($join) => $join->on('role_views.role_module_id', '=', 'role_modules.id')
                ->where('role_views.status', 1))
            ->join('views', fn ($join) => $join->on('views.id', '=', 'role_views.view_id')
                ->where('views.status', 1)->whereNull('views.deleted_at'))
            ->join('components', fn ($join) => $join->on('components.id', '=', 'views.component_id')
                ->whereNull('components.deleted_at'))
            ->leftJoin('role_view_actions', 'role_view_actions.role_view_id', '=', 'role_views.id')
            ->leftJoin('actions', fn ($join) => $join->on('actions.id', '=', 'role_view_actions.action_id')
                ->where('actions.status', 1)->whereNull('actions.deleted_at'))
            ->where('role_modules.role_id', $roleId)
            ->where('role_modules.status', 1)
            ->orderBy('role_modules.id')->orderBy('role_views.id')->orderBy('role_view_actions.id')
            ->get(['components.key as component', 'actions.name as action']);

        $permissions = [];
        foreach ($rows as $row) {
            $permissions[$row->component] ??= [];
            if ($row->action !== null) {
                $permissions[$row->component][$row->action] = true;
            }
        }

        return $permissions;
    }
}
