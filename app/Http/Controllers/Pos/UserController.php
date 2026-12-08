<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Waiter;
use App\Models\User;

class UserController extends Controller
{
    public function accountInfo()
    {
        $user = auth()->user();
        $waiter = Waiter::where("userId", $user->id)->first();
        $user->waiterId = $waiter ? $waiter->id : null;
        $user->waiter = $waiter;
        return response([
            "status" => 200,
            "message" => "Fetching account info",
            "user" => $user
        ], 200);
    }

    public function saveUser(Request $req) {
        $user = auth()->user();
        try {
            if($user){
                $users = User::findOrFail($user->id);
                $data = [
                    'username' => $req->username,
                    'firstName' => $req->firstname,
                    'lastName' => $req->lastname,
                    'email' => $req->email,
                    'phoneNumber' => $req->phone,
                ];
                if(!empty($req->password)) {
                    $data["password"] = bcrypt($req->password);
                }
                $users->update($data);
                $waiter = Waiter::where("userId", $user->id)->first();
                if($waiter){
                    $waiter->update([
                        "code" => $req->code,
                        "firstName" => $req->firstname,
                        "lastName" => $req->lastname,
                        "phone" => $req->phone,
                        "email" => $req->email,
                        "dob" => $req->dob,
                        "gender" => $req->gender,
                        "address" => $req->address,
                    ]);
                }
            }

            return response()->json([
                "status" => "success",
                "message" => "save user is successfully!"
            ]);
        } catch (\Exception $th) {
            return response()->json([
                "status" => "fail",
                "message" => $th->getMessage()
            ]);
        }
    }
}
