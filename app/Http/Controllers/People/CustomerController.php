<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Store;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = isset($request["query"]) ? $request["query"] : "";

        $data = Customer::where(function($query) use ($search){
            $query->where("customerName", "LIKE", "%".$search."%")
                ->orWhere("phone", "LIKE", "%".$search."%");
        })->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function($query){
            $query->dob = Carbon::parse($query->dob)->format("d M Y");
        });
        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "customerName" => request("customerName"),
            "phone" => request("phone"),
            "address" => request("address"),
            "email" => request("email"),
            "dob" =>  Carbon::parse(request("dob"))->toDate(),
            "gender" => request("gender"),
            "storeId" => request("storeId")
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
        $model = Customer::findOrFail($request->id);

        return response()->json([
            'message' => 'Get Customer detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $roles = Customer::get();
        $roles->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });
        $stores = Store::where("isActive", true)->get();
        return response()->json([
            "status" => "success",
            "data" => $roles,
            "stores" => $stores
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Customer::findOrFail($id);
        ActivityLogger::log('delete', 'Customer', 'Delete Customer: '.$model->customerName, $model->toArray(), null);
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
                $model = Customer::find($id);
                ActivityLogger::log('update', 'Customer', 'Update Customer: '.$model->customerName, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'Customer', 'Create Customer: '.$data['customerName'], null, $data);
                return Customer::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
