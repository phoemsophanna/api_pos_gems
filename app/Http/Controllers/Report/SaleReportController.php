<?php

namespace App\Http\Controllers\Report;

use App\Exports\SaleReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Carat;
use App\Models\Category;
use App\Models\Color;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\Store;
use App\Models\Waiter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class SaleReportController extends Controller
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
        $fromDate = request("fromDate");
        $toDate = request("toDate");
        $status = request("status");
        $billerId = request("billerId");
        $data = OrderItem::whereHas("order", function ($order) use ($storeId, $fromDate, $toDate, $search, $status, $billerId) {
            $order->when($storeId != null, function ($query) use ($storeId) {
                $query->where("storeId", $storeId);
            })->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                $startDate = Carbon::parse($fromDate)->startOfDay();
                $endDate   = Carbon::parse($toDate)->endOfDay();
                $query->whereBetween('created_at', [$startDate, $endDate]);
            })->where(function ($query) use ($search) {
                $query->where("orderNumber", "LIKE", "%$search%");
            })->when($status, function ($query) use ($status) {
                $query->where("status", $status);
            })->when($billerId != null, function ($query) use ($billerId) {
                $query->where("waiterId", $billerId);
            });
        })->when($productId != null, function ($query) use ($productId) {
            $query->where("productId", $productId);
        })->when($variantId != null, function ($query) use ($variantId) {
            $query->where("variationId", $variantId);
        })->orderBy('id', 'desc')->paginate(request('pageSize', 10));

        $data->each(function ($query) {
            $order = $query->order;
            $query->orderNumber = $order ? $order->orderNumber : null;
            $query->orderDate = $order ?  Carbon::parse($order->created_at)->format("Y-m-d H:i A") : null;
            $productVariation = ProductVariation::where("id", $query->variationId)->first();
            if ($productVariation) {
                $names = [];
                $color = Color::where("id", $productVariation->colorId)->first();
                if ($color) {
                    array_push($names, $color->name);
                }
                $shape = Shape::where("id", $productVariation->shapeId)->first();
                if ($shape) {
                    array_push($names, $shape->name);
                }
                $size = Size::where("id", $productVariation->sizeId)->first();
                if ($size) {
                    array_push($names, $size->name);
                }
                $carat = Carat::where("id", $productVariation->caratId)->first();
                if ($carat) {
                    array_push($names, $carat->name);
                }
                $query->variationLabel = implode(", ", $names);
                $query->productCode = $productVariation->sku ? $productVariation->sku : $query->productCode;
            }
            $biller = Waiter::find($order->waiterId);
            $query->biller = $biller ? $biller->code . " - " . $biller->firstName . " " . $biller->lastName : "Unknown";
            $query->status = $order->status;
            $query->makeHidden(["order"]);
        });

        return response()->json($data, 200);
    }

    public function saleReportDashboard()
    {
        $search = request("query", "");
        $storeId = request("storeId");
        $productId = request("productId");
        $variantId = request("variantId");
        $fromDate = request("fromDate");
        $toDate = request("toDate");
        $status = request("status");
        $billerId = request("billerId");

        $baseQuery = function ($orderItem) use ($storeId, $fromDate, $toDate, $search, $status, $billerId, $productId, $variantId) {
            $orderItem->whereHas("order", function ($order) use ($storeId, $fromDate, $toDate, $search, $status, $billerId) {
                $order->when($storeId, fn($query) => $query->where("storeId", $storeId))
                    ->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                        $startDate = Carbon::parse($fromDate)->startOfDay();
                        $endDate   = Carbon::parse($toDate)->endOfDay();
                        $query->whereBetween('created_at', [$startDate, $endDate]);
                    })->where(function ($query) use ($search) {
                        $query->where("orderNumber", "LIKE", "%$search%");
                    })->when($status, function ($query) use ($status) {
                        $query->where("status", $status);
                    })->when($billerId != null, function ($query) use ($billerId) {
                        $query->where("waiterId", $billerId);
                    });
            });
        };

        $orderItem = OrderItem::query()
            ->tap($baseQuery)
            ->when($productId, fn($query) => $query->where("productId", $productId))
            ->when($variantId, fn($query) => $query->where("variationId", $variantId));

        $totalAmount = (clone $orderItem)->sum("totalCost");
        $totalPaid = (clone $orderItem)->whereHas('order', fn($q) => $q->where("paymentStatus", "paid"))->sum("totalCost");
        $totalUnpaid = (clone $orderItem)->whereHas('order', fn($q) => $q->whereIn("paymentStatus", ["partial_paid", "unpaid"]))->sum("totalCost");

        $productIds = (clone $orderItem)->select("productId")->pluck("productId");
        $totalSoldOutQty = -1 * (int) (InventoryTransaction::where("type", 'sale')->whereIn("productId", $productIds)->sum("quantity"));

        return response()->json([
            "totalSoldQty" => $totalSoldOutQty,
            "totalAmount" => $totalAmount,
            "totalPaid" => $totalPaid,
            "totalUnpaid" => $totalUnpaid
        ], 200);
    }

    public function exportSaleReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "storeId",
                "productId",
                "variantId",
                "fromDate",
                "toDate",
                "status",
                "billerId"
            ]);

            return $this->excel->download(
                new SaleReportExcel($filters),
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

        $billers = Waiter::where("isActive", true)->get();
        $billers->each(function ($query) {
            $query->value = $query->id;
            $query->label = "{$query->code} - {$query->firstName} {$query->lastName}";
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $stores,
                "billers" => $billers,
                "statusList" => [
                    ["value" => "draft", "label" => "Draft"],
                    ["value" => "pending", "label" => "Pending"],
                    ["value" => "confirmed", "label" => "Confirmed"],
                    ["value" => "completed", "label" => "Completed"],
                    ["value" => "cancelled", "label" => "Cancelled"],
                    ["value" => "returned", "label" => "Returned"],
                ]
            ]
        ], 200);
    }

    public function productSearch(Request $request)
    {
        $search = request('query', "");

        $data = Product::select("id", "name", "productType", "sku")
            ->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%$search%")
                    ->orWhere('sku', 'LIKE', "%$search%")
                    ->orWhereIn('id', function ($sub) use ($search) {
                        $sub->select('productId')           // change if your FK is different
                            ->from('product_variations')
                            ->where('sku', 'LIKE', "%{$search}%");
                    });
            })
            ->where("isActive", true)
            ->orderBy('sku', 'asc')
            ->limit(10)
            ->get();

        $data->each(function ($query) {
            $query->label = $query->sku . " - " . $query->name;
            if ($query->productType == "VARIANT_PRODUCT") {
                $variations = ProductVariation::where("productId", $query->id)->orderBy("id", "asc")->get();
                $variations->each(function ($query1) {
                    $names = [];
                    $color = Color::where("id", $query1->colorId)->first();
                    if ($color) {
                        array_push($names, $color->name);
                    }
                    $shape = Shape::where("id", $query1->shapeId)->first();
                    if ($shape) {
                        array_push($names, $shape->name);
                    }
                    $size = Size::where("id", $query1->sizeId)->first();
                    if ($size) {
                        array_push($names, $size->name);
                    }
                    $carat = Carat::where("id", $query1->caratId)->first();
                    if ($carat) {
                        array_push($names, $carat->name);
                    }
                    $query1->label = ($query1->sku ? ($query1->sku  . " - ") : "") . implode(", ", $names);
                    $query1->value = json_encode(["productId" => $query1->productId, "variantId" => $query1->id, "label" => $query1->label]);
                });
                $query->options = $variations;
            }
            $query->value = json_encode(["productId" => $query->id, "variantId" => null, "label" => $query->label]);
        });

        return response()->json([
            "status" => "success",
            "data" => $data
        ], 200);
    }
}
