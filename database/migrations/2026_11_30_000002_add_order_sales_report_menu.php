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

        $existingSalesMenu = DB::table('menus')->where('link', '/sales-report')->first();
        $existingOrderSalesMenu = DB::table('menus')->where('link', '/order-sales-report')->first();

        if ($existingSalesMenu) {
            DB::table('menus')
                ->where('id', $existingSalesMenu->id)
                ->update(['label' => 'Products Sales Report']);
        }

        if (!$existingOrderSalesMenu) {
            $insertData = [
                'parentId' => $existingSalesMenu->parentId ?? null,
                'label' => 'Sales Report',
                'icon' => $existingSalesMenu->icon ?? null,
                'submenuHdr' => $existingSalesMenu->submenuHdr ?? null,
                'link' => '/order-sales-report',
                'submenuOpen' => $existingSalesMenu->submenuOpen ?? 0,
                'showSubRoute' => $existingSalesMenu->showSubRoute ?? 0,
                'hasSubRoute' => 0,
                'ordering' => isset($existingSalesMenu->ordering) ? max(0, ((int) $existingSalesMenu->ordering) - 1) : 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn('menus', 'type')) {
                $insertData['type'] = $existingSalesMenu->type ?? 'admin';
            }
            if (Schema::hasColumn('menus', 'model')) {
                $insertData['model'] = $existingSalesMenu->model ?? null;
            }

            $newMenuId = DB::table('menus')->insertGetId($insertData);

            if ($existingSalesMenu && Schema::hasTable('menu_permissions')) {
                $permIds = DB::table('menu_permissions')
                    ->where('menuId', $existingSalesMenu->id)
                    ->pluck('permissionId');

                foreach ($permIds as $permId) {
                    DB::table('menu_permissions')->insert([
                        'menuId' => $newMenuId,
                        'permissionId' => $permId,
                    ]);
                }
            }

            if ($existingSalesMenu && Schema::hasTable('role_menus')) {
                $roleIds = DB::table('role_menus')
                    ->where('menuId', $existingSalesMenu->id)
                    ->pluck('roleId');

                foreach ($roleIds as $roleId) {
                    DB::table('role_menus')->insert([
                        'roleId' => $roleId,
                        'menuId' => $newMenuId,
                    ]);
                }
            }

            if ($existingSalesMenu && Schema::hasTable('role_menu_permissions')) {
                $rolePerms = DB::table('role_menu_permissions')
                    ->where('menuId', $existingSalesMenu->id)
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
    }

    public function down(): void
    {
        if (!Schema::hasTable('menus')) {
            return;
        }

        $menu = DB::table('menus')->where('link', '/order-sales-report')->first();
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

        DB::table('menus')
            ->where('link', '/sales-report')
            ->update(['label' => 'Sales Report']);
    }
};
