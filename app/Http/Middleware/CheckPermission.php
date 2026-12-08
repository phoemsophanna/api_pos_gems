<?php

namespace App\Http\Middleware;

use App\Models\Menu;
use App\Models\RoleMenu;
use App\Models\RoleMenuPermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    private const PERMISSIONS = [
        'create' => 1,
        'edit' => 3,
        'update' => 3,
        'view' => 4,
        'delete' => 5,
        'sale_returns' => 8,
    ];

    public function handle(
        Request $request,
        Closure $next,
        string $label,
        string $action = 'auto',
        string $type = 'admin'
    ): Response {
        $user = $request->user();

        if ($user && ($user->isSuperAdmin || ($type === 'admin' && (int) $user->id === 1))) {
            return $next($request);
        }

        $action = $action === 'auto' ? $this->actionFor($request) : $action;
        $permissionId = self::PERMISSIONS[$action] ?? null;

        if ($user && $permissionId !== null) {
            $menuIds = Menu::query()
                ->where('label', $label)
                ->where('type', $type)
                ->pluck('id');

            foreach ($menuIds as $menuId) {
                $hasMenu = RoleMenu::query()
                    ->where('roleId', $user->roleId)
                    ->where('menuId', $menuId)
                    ->exists();

                $hasPermission = RoleMenuPermission::query()
                    ->where('roleId', $user->roleId)
                    ->where('menuId', $menuId)
                    ->where('permissionId', $permissionId)
                    ->exists();

                if ($hasMenu && $hasPermission) {
                    return $next($request);
                }
            }
        }

        return response()->json([
            'status' => 'fail',
            'message' => 'You do not have permission to access this resource.',
        ], Response::HTTP_FORBIDDEN);
    }

    private function actionFor(Request $request): string
    {
        $uri = strtolower($request->route()->uri());

        if (str_contains($uri, 'update-') || str_contains($uri, 'savepermission')) {
            return 'update';
        }

        if (str_contains($uri, 'export-excel')) {
            return 'export';
        }

        if (str_contains($uri, 'return-sales')) {
            return 'sale_returns';
        }

        if ($request->method() === 'POST' && $request->filled('id')) {
            return 'update';
        }

        return match ($request->method()) {
            'GET', 'HEAD' => 'view',
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => '',
        };
    }
}
