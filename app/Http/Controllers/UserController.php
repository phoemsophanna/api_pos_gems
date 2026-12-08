<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $data = User::where('id', '!=', auth()->user()->id)->where('isSuperAdmin', false)->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $roles = Role::pluck('title', 'id');
        $data->each(function($query) use ($roles) {
            $query->role = $query->isSuperAdmin ? "Super Admin" : ($roles[$query->roleId] ?? "");
            $query->createdon = Carbon::parse($query->created_at)->toDateTimeString();
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            'roleId' => request('roleId'),
            'username' => request('username'),
            'firstName' => request('firstName'),
            'lastName' => request('lastName'),
            'email' => request('email'),
            'phoneNumber' => request('phoneNumber'),
            'note' => request('note'),
            'isActive' => request('isActive', true),
            'canChangeWaiter' => filter_var(request('canChangeWaiter', false), FILTER_VALIDATE_BOOLEAN),
            'image' => request('image'),
            'type' => 'admin'
        ];

        if ($request->password) {
            $dataForm['password'] = bcrypt($request->password);
        }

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
        $model = User::findOrFail($request->id);
        $role = Role::find($model->roleId);
        if ($role) {
            $role->label = $role->title;
            $role->value = $role->id;
        }
        $model->role = $role;
        return response()->json([
            'message' => 'Get user detail success.',
            'status' => 'success',
            'model' => $model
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
        $model = User::findOrFail($id);
        ActivityLogger::log('delete', 'User', 'Delete User: '.$model->username, $model->toArray(), null);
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
                User::where('id', $id)->update($data);
                ActivityLogger::log('update', 'User', 'Update User: '.$data['username'], null, $data);
            } else {
                $model = User::create($data);
                ActivityLogger::log('create', 'User', 'Create User: '.$model->username, null, $data);
                return $model;
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
