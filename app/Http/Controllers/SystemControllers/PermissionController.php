<?php

namespace App\Http\Controllers\SystemControllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Menu;
use App\Models\MenuPermission;
use App\Models\RoleMenu;
use App\Models\RoleMenuPermission;

class PermissionController extends Controller
{
    public function getUserPermission()
    {
        try {
            $user = auth()->user();
            $superAdminId = $user->id;
            if ($user->id == 1) {
                $superAdminId = -1;
                $menus = Menu::where('type', 'admin')->get();
                $menuPermissions = [];
                foreach ($menus as $menu) {
                    $permissionIds = MenuPermission::where('menuId', $menu->id)
                        ->pluck('permissionId');
                    if ($permissionIds->isNotEmpty()) {
                        $menuPermissions[] = [
                            'menuId' => $menu->id,
                            'permissions' => $permissionIds,
                        ];
                    }
                }
            } else {
                $roleMenus = RoleMenu::where('roleId', $user->roleId)->get();
                $menuIds = $roleMenus->pluck('menuId');
                $menus = Menu::whereIn('id', $menuIds)
                    ->where('type', 'admin')
                    ->get()
                    ->keyBy('id');
                $menuPermissions = [];
                foreach ($roleMenus as $roleMenu) {
                    $permissionIds = RoleMenuPermission::where('roleId', $roleMenu->roleId)
                        ->where('menuId', $roleMenu->menuId)
                        ->pluck('permissionId');
                    if ($permissionIds->isNotEmpty() && isset($menus[$roleMenu->menuId])) {
                        $menuPermissions[] = [
                            'menuId' => $roleMenu->menuId,
                            'permissions' => $permissionIds,
                        ];
                    }
                }
                $menus = $menus->values();
            }
            return response()->json([
                'menus' => $menus,
                'permissions' => $menuPermissions,
                'superAdminId' => $superAdminId
            ]);
        } catch (\Exception $th) {
            return response()->json([
                "status" => "fail",
                "message" => $th->getMessage()
            ]);
        }
    }
}
