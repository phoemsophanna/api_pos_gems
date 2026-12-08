<?php

namespace App\Http\Controllers\SystemControllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use App\Models\ActivityLog;

class ActivityLogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if(Auth::id() == 1){
            $data = ActivityLog::with("user")->orderBy('id', 'desc')->paginate(request('per_page', 10));
        } else {
            $data = ActivityLog::with("user")->where('user_id', "!=", 1)->orderBy('id', 'desc')->paginate(request('per_page', 10));
        }

        return response()->json($data, 200);
    }

    public function show(Request $request)
    {
        $model = ActivityLog::with("user")->findOrFail($request->id);
        
        return response()->json([
            'status' => 'success',
            'result' => $model
        ], 200);
    }
}
