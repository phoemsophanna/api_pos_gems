<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class SupplierController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = Supplier::orderBy('id', 'desc')->paginate(request('per_page', 10));

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            'code' => request('code'),
            'name' => request('name'),
            'contactPerson' => request('contactPerson'),
            'phone' => request('phone'),
            'phoneSecondary' => request('phoneSecondary'),
            'email' => request('email'),
            'address' => request('address'),
            'city' => request('city'),
            'country' => request('country', "Cambodia"),
            'taxNumber' => request('taxNumber'),
            'leadTimeDays' => request('leadTimeDays', 0),
            'minimumOrderAmount' => request('minimumOrderAmount', 0.0),
            'currency' => request('currency', "USD"),
            'notes' => request('notes'),
            'rating' => request('rating'),
            'image' => request('image'),
            "ordering" => request("ordering", 0),
            "isActive" => request("isActive", true)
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
        $model = Supplier::findOrFail($request->id);

        return response()->json([
            'message' => 'Get Supplier detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $roles = Supplier::where("isActive", true)->get();
        $roles->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });
        return response()->json([
            "status" => "success",
            "data" => $roles
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Supplier::findOrFail($id);
        ActivityLogger::log('delete', 'Supplier', 'Delete Supplier: '.$model->name, $model->toArray(), null);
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
                $model = Supplier::find($id);
                ActivityLogger::log('update', 'Supplier', 'Update Supplier: '.$model->name, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'Supplier', 'Create Supplier: '.$data['name'], null, $data);
                return Supplier::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
