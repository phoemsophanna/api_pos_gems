<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Waiter;
use App\Models\Store;
use App\Models\Role;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class WaiterController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = Waiter::orderBy('id', 'desc')->paginate(request('per_page', 10));

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = User::find($request->userId);
        $userData = [
            'username' => request('username'),
            'firstName' => request('firstName'),
            'lastName' => request('lastName'),
            'email' => request('email'),
            'phoneNumber' => request('phone'),
            'note' => request('notes'),
            'isActive' => request('isActive', true),
            'image' => request('image'),
            'roleId' => request("roleId"),
            "storeId" => request("storeId"),
            'type' => 'biller',
        ];

        if ($request->password) {
            $userData['password'] = bcrypt($request->password);
        }

        if (!$user) {
            $user = User::create($userData);
        } else {
            User::where("id", $request->userId)->update($userData);
        }

        $dataForm = [
            "userId" => $user->id,
            "code" => request("code"),
            "firstName" => request("firstName"),
            "lastName" => request("lastName"),
            "phone" => request("phone"),
            "email" => request("email"),
            "dob" => request("dob"),
            "gender" => request("gender"),
            "notes" => request("notes"),
            "address" => request("address"),
            'image' => request('image'),
            "ordering" => request("ordering", 0),
            "isActive" => request("isActive", true),
            "commission_plan_id" => request("commission_plan_id", null)
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        return response()->json([
            'message' => 'Save record is successfully.',
            'status' => 'success'
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $model = Waiter::findOrFail($request->id);
        $user = User::find($model->userId);
        $model->username = $user ? $user->username : "";
        $model->roleId = $user ? $user->roleId : "";
        $model->storeId = $user ? $user->storeId : "";

        return response()->json([
            'message' => 'Get Waiter detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $store = Store::where("isActive", 1)->orderby("ordering", "asc")->get();
        $store->each(function($query){
            $query->label = $query->name;
            $query->value = $query->id;
        });
        $roles = Role::where("isActive", true)->get();
        $roles->each(function($query) {
            $query->value = $query->id;
            $query->label = $query->title;
        });
        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $store,
                "roles" => $roles
            ]
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Waiter::findOrFail($id);
        ActivityLogger::log('delete', 'Waiter', 'Delete Waiter: '.$model->name, $model->toArray(), null);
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
                $model = Waiter::find($id);
                ActivityLogger::log('update', 'Waiter', 'Update Waiter: '.$model->firstName.' '.$model->lastName, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'Waiter', 'Create Waiter: '.$data['firstName'].' '.$data['lastName'], null, $data);
                return Waiter::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
