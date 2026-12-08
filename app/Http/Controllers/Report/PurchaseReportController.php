<?php

namespace App\Http\Controllers\Report;

use App\Exports\PurchaseReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class PurchaseReportController extends Controller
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
        $productId = request("productId");
        $variantId = request("variantId");
        $data = PurchaseOrderItem::whereHas("purchaseOrder", function ($purchase) use ($storeId, $request, $search) {
            $purchase->when($storeId != null, function ($query) use ($storeId) {
                $query->where("storeId", $storeId);
            })->when($search, function($query) use ($search) {
                $query->where("poNumber", "like", "%".$search."%");
            })->when($request->filled('status'), function($query) use ($request){
                $query->where("status", $request->status);
            })->when($request->filled('fromDate') && $request->filled('toDate'), function ($query) use ($request) {
                $startDate = Carbon::parse($request->fromDate)->startOfDay();
                $endDate   = Carbon::parse($request->toDate)->endOfDay();
                $query->whereBetween('orderDate', [$startDate, $endDate]);
            });
        })->when($productId != null, function ($query) use ($productId) {
            $query->where("productId", $productId);
        })->when($variantId != null, function ($query) use ($variantId) {
            $query->where("variantId", $variantId);
        })->orderBy('id', 'desc')->paginate(request('per_page', 10));

        $data->each(function ($query) {
            $purchase = $query->purchaseOrder;
            $query->purchaseNumber = $purchase ? $purchase->poNumber : null;
            $query->orderDate = $purchase ? $purchase->orderDate : null;
            $query->orderTime = $purchase ? Carbon::parse($purchase->created_at)->format("H:i A") : null;

            $supplier = Supplier::find($purchase->supplierId);
            $query->supplierName = $supplier ? $supplier->name : "Unknown";
            $product = Product::find($query->productId);
            $query->productSku = $product ? $product->sku : null;
            $query->productName = $product ? $product->name : "Unknown";
            $images = $product ? json_decode($product->images) : [];
            $query->productImage = count($images) > 0 ? $images[0] : null;
            $query->status = $purchase ? $purchase->status : null;
            $query->makeHidden(["purchaseOrder"]);
        });

        return response()->json($data, 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "storeId",
                "fromDate",
                "toDate",
                "productId",
                "variantId",
                "status"
            ]);

            return $this->excel->download(
                new PurchaseReportExcel($filters),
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

    public function dashboard(Request $request)
    {
        $search = request("query", "");
        $storeId = request("storeId");
        $productId = request("productId");
        $variantId = request("variantId");
        $fromDate = request("fromDate");
        $toDate = request("toDate");
        
        $baseQuery = function ($query) use ($storeId, $fromDate, $toDate) {
            $query->whereHas('purchaseOrder', function ($po) use ($storeId, $fromDate, $toDate) {
                $po->when($storeId, fn($q) => $q->where('storeId', $storeId))
                    ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                        $start = Carbon::parse($fromDate)->startOfDay();
                        $end   = Carbon::parse($toDate)->endOfDay();
                        $q->whereBetween('orderDate', [$start, $end]);
                    });
            });
        };

        $itemQuery = PurchaseOrderItem::query()
            ->tap($baseQuery)
            ->when($productId, fn($q) => $q->where('productId', $productId))
            ->when($variantId, fn($q) => $q->where('variantId', $variantId));

        $totalOrdered   = (clone $itemQuery)->sum('quantityOrdered');
        $totalReceived  = (clone $itemQuery)->sum('quantityReceived');
        $totalReturned  = (clone $itemQuery)->sum('quantityReturned');

        $totalPurchaseAmount = (clone $itemQuery)
            ->whereHas('purchaseOrder', fn($q) => $q->where('status', '!=', 'returned'))
            ->sum('subtotal');

        return response()->json([
            'totalOrdered'      => (int) $totalOrdered,
            'totalReceived'     => (int) $totalReceived,
            'totalReturned'     => (int) $totalReturned,
            'totalPurchaseAmount' => (float) $totalPurchaseAmount,
        ]);
    }
}
