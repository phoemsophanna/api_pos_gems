<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ExtraProduct;
use App\Models\Order;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class ExtraProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = ExtraProduct::orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function($query) {
            $order = Order::find($query->orderId);
            $query->orderNumber = $order ? $order->orderNumber : null;
            $query->orderDate = $order ? Carbon::parse($order->created_at)->format("d-m-Y h:i A") : null;
            $query->orderStatus = $order ? $order->status : null;
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "orderId" => request("orderId"),
            "billerId" => request("billerId"),
            "name" => request("name"),
            "imagePreview" => request("imagePreview"),
            "sku" => request("sku"),
            "unitPrice" => request("unitPrice", 0.0),
            "discount" => request("discount", 0.0),
            "qty" => request("qty", 0)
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
        $model = ExtraProduct::findOrFail($request->id);
        
        return response()->json([
            'message' => 'Get ExtraProduct detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $roles = ExtraProduct::where("isActive", true)->get();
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
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = ExtraProduct::findOrFail($id);
        ActivityLogger::log('delete', 'ExtraProduct', 'Delete ExtraProduct: '.$model->name, $model->toArray(), null);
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
                $model = ExtraProduct::find($id);
                ActivityLogger::log('update', 'ExtraProduct', 'Update ExtraProduct: '.$model->name, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'ExtraProduct', 'Create ExtraProduct: '.$data['name'], null, $data);
                return ExtraProduct::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
