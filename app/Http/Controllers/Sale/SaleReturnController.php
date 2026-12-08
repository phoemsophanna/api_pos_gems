<?php

namespace App\Http\Controllers\Sale;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SaleReturn;
use Illuminate\Support\Facades\Log;

class SaleReturnController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $return = SaleReturn::with("order")->get();
        $return->each(function($query){
            $query->returnDate = \Carbon\Carbon::parse($query->returnDate)->format("d M Y");
        });
        return response()->json($return, 200);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $return = SaleReturn::findOrFail($request->id);
        $order = $return->order;
        $orderItems = $order->orderItems;
        return response()->json([
            "status" => "success",
            "detail" => $return
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    public function updateStatus(Request $request) {
        try {
            $result = false;
            $return = SaleReturn::findOrFail($request->id);
            if($return){
                $result = $return->update([
                    "status" => $request->status
                ]);

                return response()->json([
                    "status" => "success",
                    "message" => "Update the status is success."
                ]);
            } else {
                return response()->json([
                    "status" => "fail",
                    "message" => "Update the status is fail."
                ]);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return response()->json([
                "status" => "fail",
                "message" => "Update status fail."
            ]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
