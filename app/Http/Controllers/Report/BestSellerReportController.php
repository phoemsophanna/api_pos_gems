<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exports\BestSellerReportExcel;
use App\Models\Product;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class BestSellerReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = request("query", "");
        $storeId = request("storeId");
        $fromDate = request("fromDate");
        $toDate = request("toDate");
        $data = Product::with([
                'category',
                'variations',
            ])
            ->withSum([
                'orderItems as sold_quantity' => function ($query) use ($storeId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($order) use ($storeId, $fromDate, $toDate) {
                        $order->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        });
                        $order->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'qty')
            ->withSum([
                'orderItems as sold_amount' => function ($query) use ($storeId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($order) use ($storeId, $fromDate, $toDate) {
                        $order->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        });
                        $order->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'totalCost')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('sold_quantity')
            ->paginate(request('pageSize', 10));

        $data->each(function($query) {
            $images = json_decode($query->images);
            $query->productImage = isset($images[0]) ? $images[0] : "";
        });

        return response()->json($data, 200);
    }

    public function exportSaleReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "storeId",
                "fromDate",
                "toDate"
            ]);

            return $this->excel->download(
                new BestSellerReportExcel($filters),
                'users_' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (\Exception $e) {
            Log::error('Export Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function dropdown()
    {
        $stores = Store::where("isActive", true)->get();
        $stores->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $stores,
            ]
        ], 200);
    }
}
