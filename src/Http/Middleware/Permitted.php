<?php

namespace Odenis\AppKit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Odenis\AppKit\Security\UserPermissions;
use Symfony\Component\HttpFoundation\Response;

final class Permitted
{
    public function handle(Request $request, Closure $next, ?string $component = null, ?string $action = null): Response
    {
        $user = Auth::user();

        if (!$user) {
            return $this->deny('User not authenticated');
        }

        if ((int) $user->role_id === UserPermissions::SUPER_ADMIN_ROLE_ID) {
            return $next($request);
        }

        $componentKey = in_array($component, [null, '', 'null'], true)
            ? ($request->input('params', [])['component'] ?? null)
            : $component;

        if (empty($componentKey)) {
            return $this->deny('Component key not provided');
        }

        if (empty($action)) {
            return $this->deny('Action not specified');
        }

        try {
            $allowed = UserPermissions::can($user, $componentKey, $action);
        } catch (\Throwable $e) {
            Log::error('Permission check error', [
                'user_id' => $user->id,
                'component' => $componentKey,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'An error occurred while validating permissions.'], 500);
        }

        if (!$allowed) {
            Log::warning('Permission denied', [
                'user_id' => $user->id,
                'component' => $componentKey,
                'action' => $action,
                'ip' => $request->ip(),
            ]);

            return $this->deny('Insufficient permissions');
        }

        return $next($request);
    }

    private function deny(string $reason): Response
    {
        return response()->json(['error' => $reason, 'code' => 'ACCESS_DENIED'], 403);
    }
}
