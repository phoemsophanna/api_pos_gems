<?php

namespace App\Http\Controllers\Report;

use App\Exports\SoldStockReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Models\Waiter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class SoldStockReportController extends Controller
{

    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = request('query', '');
        $storeId = request('storeId');
        $billerId = request('billerId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');
        $pageSize = request('pageSize', 10);

        $data = Product::query()
            ->when($search, function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->withSum([
                'orderItems as sold_quantity' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'qty')
            ->withSum([
                'orderItems as sold_discount' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'discount')
            ->withSum([
                'orderItems as sold_tax' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'taxAmount')
            ->withSum([
                'orderItems as sold_amount' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'totalCost')
            ->orderByDesc('sold_quantity')
            ->paginate($pageSize);

        $data->getCollection()->transform(function ($item) {
            $item->productId = $item->id;
            $item->name = $item->name;
            $item->productCode = $item->sku;
            $item->qty = (float) ($item->sold_quantity ?? 0);
            $item->discount = (float) ($item->sold_discount ?? 0);
            $item->tax = (float) ($item->sold_tax ?? 0);
            $item->grandtotal = (float) ($item->sold_amount ?? 0);

            $productImages = json_decode($item->images, true);
            $item->productImage = is_array($productImages) && isset($productImages[0])
                ? $productImages[0]
                : '';

            $item->makeHidden([
                'id',
                'images',
                'sku',
                'sold_quantity',
                'sold_discount',
                'sold_tax',
                'sold_amount',
            ]);

            return $item;
        });

        return response()->json($data, 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                'query',
                'storeId',
                'billerId',
                'fromDate',
                'toDate'
            ]);

            return $this->excel->download(
                new SoldStockReportExcel($filters),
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

        $biller = Waiter::where("isActive", true)->get();
        $biller->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->firstName . ' ' . $query->lastName;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $stores,
                "billers" => $biller
            ]
        ], 200);
    }
}
