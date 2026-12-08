<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\CommissionPlan;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class CommissionPlanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $req)
    {
        $search = isset($req["query"]) ? $req["query"] : "";
        $data = CommissionPlan::orderBy('id', 'desc')
                ->where("name", "LIKE", "%".$search."%")->paginate(request('per_page', 10));
        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "name" => request("name", null),
            "type" => request("type", "percentage"),
            "default_rate" => request("default_rate", 0)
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

    public function dropdown(Request $req)
    {
        $search = isset($req["query"]) ? $req["query"] : "";
        $commissions = CommissionPlan::where("name", "LIKE", "%".$search."%")->get();
        return response()->json([
            "status" => "success",
            "commissions" => $commissions
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $model = CommissionPlan::findOrFail($request->id);
        
        return response()->json([
            'message' => 'Get commission plan detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = CommissionPlan::findOrFail($id);
        ActivityLogger::log('delete', 'CommissionPlan', 'Delete Commission Plan: '.$model->name, $model->toArray(), null);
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
                $model = CommissionPlan::find($id);
                ActivityLogger::log('update', 'CommissionPlan', 'Update Commission Plan: '.$model->name, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'CommissionPlan', 'Create Commission Plan: '.$data['name'], null, $data); 
                return CommissionPlan::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
