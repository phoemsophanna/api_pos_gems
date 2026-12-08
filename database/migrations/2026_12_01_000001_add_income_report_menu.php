<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('menus')) {
            return;
        }

        $existingIncomeMenu = DB::table('menus')->where('link', '/income-report')->first();
        if ($existingIncomeMenu) {
            return;
        }

        $referenceMenu = DB::table('menus')->where('link', '/purchase-report')->first()
            ?? DB::table('menus')->where('link', '/order-sales-report')->first()
            ?? DB::table('menus')->where('link', '/sales-report')->first();

        $insertData = [
            'parentId' => $referenceMenu->parentId ?? null,
            'label' => 'Income Report',
            'icon' => 'chart-ppf',
            'submenuHdr' => $referenceMenu->submenuHdr ?? 'Reports',
            'link' => '/income-report',
            'submenuOpen' => $referenceMenu->submenuOpen ?? 0,
            'showSubRoute' => $referenceMenu->showSubRoute ?? 0,
            'hasSubRoute' => 0,
            'ordering' => isset($referenceMenu->ordering) ? ((int) $referenceMenu->ordering) + 1 : 10,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('menus', 'type')) {
            $insertData['type'] = $referenceMenu->type ?? 'admin';
        }
        if (Schema::hasColumn('menus', 'model')) {
            $insertData['model'] = $referenceMenu->model ?? null;
        }

        $newMenuId = DB::table('menus')->insertGetId($insertData);

        if ($referenceMenu && Schema::hasTable('menu_permissions')) {
            $permIds = DB::table('menu_permissions')
                ->where('menuId', $referenceMenu->id)
                ->pluck('permissionId');

            foreach ($permIds as $permId) {
                DB::table('menu_permissions')->insert([
                    'menuId' => $newMenuId,
                    'permissionId' => $permId,
                ]);
            }
        } elseif (Schema::hasTable('menu_permissions') && Schema::hasTable('permissions')) {
            $viewPerm = DB::table('permissions')->where('id', 4)->first();
            if ($viewPerm) {
                DB::table('menu_permissions')->insert([
                    'menuId' => $newMenuId,
                    'permissionId' => $viewPerm->id,
                ]);
            }
        }

        if ($referenceMenu && Schema::hasTable('role_menus')) {
            $roleIds = DB::table('role_menus')
                ->where('menuId', $referenceMenu->id)
                ->pluck('roleId');

            foreach ($roleIds as $roleId) {
                DB::table('role_menus')->insert([
                    'roleId' => $roleId,
                    'menuId' => $newMenuId,
                ]);
            }
        }

        if ($referenceMenu && Schema::hasTable('role_menu_permissions')) {
            $rolePerms = DB::table('role_menu_permissions')
                ->where('menuId', $referenceMenu->id)
                ->get();

            foreach ($rolePerms as $rp) {
                DB::table('role_menu_permissions')->insert([
                    'roleId' => $rp->roleId,
                    'menuId' => $newMenuId,
                    'permissionId' => $rp->permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('menus')) {
            return;
        }

        $menu = DB::table('menus')->where('link', '/income-report')->first();
        if ($menu) {
            if (Schema::hasTable('menu_permissions')) {
                DB::table('menu_permissions')->where('menuId', $menu->id)->delete();
            }
            if (Schema::hasTable('role_menus')) {
                DB::table('role_menus')->where('menuId', $menu->id)->delete();
            }
            if (Schema::hasTable('role_menu_permissions')) {
                DB::table('role_menu_permissions')->where('menuId', $menu->id)->delete();
            }
            DB::table('menus')->where('id', $menu->id)->delete();
        }
    }
};
