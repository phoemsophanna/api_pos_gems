<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Waiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Models\Menu;
use App\Models\RoleMenu;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        if (Auth::attempt($validator->validated())) {
            $user = Auth::user();
            if(!$this->checkPermission()) {
                return response()->json([
                    "status" => "fail",
                    "message" => "You do not have permission to access this resource."
                ],403);
            }
            $waiter = Waiter::where("userId", $user->id)->first();
            $user->waiterId = $waiter ? $waiter->id : null;
            $token = $user->createToken('POS_Access_Token')->accessToken;

            return response()->json([
                'status' => 200,
                'message' => "Login successfully.",
                'token' => $token,
                'user' => $user
            ]);
        }

        return response()->json(['status' => 400, 'message' => "Username or password is incorrect."], 202);
    }

    public function accountInfo()
    {
        $user = auth()->user();
        $waiter = Waiter::where("userId", $user->id)->first();
        $user->waiterId = $waiter ? $waiter->id : null;
        return response([
            "status" => 200,
            "message" => "Fetching account info",
            "user" => $user
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->token()->revoke();
        return response()->json([
            'status' => 200,
            'message' => "Logout successfully."
        ]);
    }

    private function checkPermission(): bool
    {
        $user = auth()->user();

        if ($user->isSuperAdmin == 1) {
            return true;
        }

        $menuIds = RoleMenu::where('roleId', $user->roleId)
            ->pluck('menuId');

        return Menu::whereIn('id', $menuIds)
            ->where('type', 'pos')
            ->exists();
    }
}
