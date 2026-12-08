<?php

namespace App\Http\Controllers\SystemControllers;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuPermission;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleMenu;
use App\Models\RoleMenuPermission;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = Role::orderBy('id', 'desc')->paginate(request('per_page', 10));

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "title" => request("title", null),
            "description" => request("description", null),
            "isActive" => request("isActive", true)
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        // RoleMenu::where("roleId", $result->id)->delete();
        // foreach ($request->menus as $key => $menuId) {
        //     RoleMenu::create(["roleId" => $result->id, "menuId" => $menuId]);
        // }

        // RoleMenuPermission::where('roleId', $result->id)->delete();
        // foreach ($request->permissions as $key => $permission) {
        //     foreach ($permission['permissionIds'] as $key => $permissionId) {
        //         RoleMenuPermission::create([
        //             "roleId" => $result->id, 
        //             "menuId" => $permission['menuId'][0], 
        //             "permissionId" => $permissionId
        //         ]);
        //     }
        // }

        return response()->json([
            'message' => 'Save record is successfully.',
            'status' => 'success'
        ], 200);
    }

    public function savePermission(Request $request) {
        try {
            RoleMenu::where("roleId", $request->id)->delete();
            RoleMenuPermission::where("roleId", $request->id)->delete();

            $menus = [];
            foreach ($request->menus as $menuId) {
                $menus[] = [
                    "roleId" => $request->id,
                    "menuId" => $menuId,
                ];
            }

            if (!empty($menus)) {
                RoleMenu::insert($menus);
            }

            $permissions = [];
            foreach ($request->permissions as $permission) {
                foreach ($permission['permissionIds'] as $permissionId) {
                    $permissions[] = [
                        "roleId" => $request->id,
                        "menuId" => $permission['menuId'],
                        "permissionId" => $permissionId,
                    ];
                }
            }

            if (!empty($permissions)) {
                RoleMenuPermission::insert($permissions);
            }
            ActivityLogger::log('update', 'Permission', 'Update Permission at Role: '.$request->title, null, null);
            return response()->json([
                'message' => 'Save record is successfully.',
                'status' => 'success'
            ], 200);
        } catch (\Exception $th) {
            return response()->json([
                'message' => 'Save record is fail.',
                'status' => 'fail'
            ], 200);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $model = Role::findOrFail($request->id);
        $roleMenus = RoleMenu::select("menuId")->where('roleId', $request->id)->pluck("menuId");
        $menuIds = [];
        foreach ($roleMenus as $value) {
            array_push($menuIds, (string) $value);
        }
        $model->menus = $menuIds;
        $menuPermissions = [];
        foreach ($model->menus as $key => $menuId) {
            $subMenus = Menu::where("parentId", $menuId)->count();
            if ($subMenus <= 0) {
                $roleMenuPermissions = RoleMenuPermission::select("permissionId")->where("roleId", $request->id)->where("menuId", $menuId)->pluck("permissionId");
                $permissionIds = [];
                if (count($roleMenuPermissions) > 0) {
                    foreach ($roleMenuPermissions as $value) {
                        array_push($permissionIds, (string) $value);
                    }
                }
                // array_push($menuPermissions, ["menuId" => [$menuId], "permissionIds" => $permissionIds]);
                array_push($menuPermissions, ["menuId" => $menuId, "permissionIds" => $permissionIds]);
            }
        }
        $model->permissions = $menuPermissions;
        return response()->json([
            'message' => 'Get Role detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $menus = Menu::whereNull("parentId")->with('submenuItems')->orderBy('ordering', 'asc')->get();
        $menus->each(function($menu) {
            $menuPermissionId = MenuPermission::where('menuId', $menu->id)->select('permissionId')->pluck("permissionId");
            $menu->permissions = Permission::whereIn('id', $menuPermissionId)->orderBy('ordering', 'asc')->get();
            $menu->submenuItems->each(function($sub) {
                $subPermissionId = MenuPermission::where('menuId', $sub->id)->select('permissionId')->pluck("permissionId");
                $sub->permissions = Permission::whereIn('id', $subPermissionId)->orderBy('ordering', 'asc')->get();
            });
        });
        $permissionTitles = Permission::orderBy("ordering",'asc')->get();

        return response()->json([
            'menus' => $menus,
            'permissionTitles' => $permissionTitles
        ], 200);
    }

    public function roleDropdown()
    {
        $roles = Role::where("isActive", true)->get();
        $roles->each(function($query) {
            $query->value = $query->id;
            $query->label = $query->title;
        });
        return response()->json([
            "status" => "success",
            "data" => $roles
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Role::findOrFail($id);
        ActivityLogger::log('delete', 'Role', 'Delete Role: '.$model->title, $model->toArray(), null);
        $roleMenu = RoleMenu::where('roleId', $id)->count("menuId");
        
        if ($roleMenu > 0) {
            return response()->json([
                'message' => 'Cannot delete. Role already had menu!',
                'status' => 'failed'
            ], 200);
        }

        $model->delete();

        return response()->json([
            'message' => 'Delete successfully.',
            'status' => 'success'
        ], 200);
    }

    private function _onSave($id, $data)
    {
        try {
            if ($id) {
                $model = Role::find($id);
                ActivityLogger::log('update', 'Role', 'Update Role: '.$model->title, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                $model = Role::create($data);
                ActivityLogger::log('create', 'Role', 'Create Role: '.$model->title, null, $data);
                return $model;
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
