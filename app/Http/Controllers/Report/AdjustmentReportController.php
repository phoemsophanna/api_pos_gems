<?php

namespace App\Http\Controllers\Report;

use App\Exports\AdjustmentReportExcel;
use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Waiter;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class AdjustmentReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = $request->input('query', '');
        $warehouseId = $request->input('warehouseId');
        $billerId = $request->input('billerId');
        $fromDate = $request->input('fromDate');
        $toDate = $request->input('toDate');
        $pageSize = $request->input('pageSize', 10);
        $lang = $request->header("Accept-Language");

        $data = InventoryTransaction::query()
            ->where('type', 'adjustment')
            ->when($warehouseId, function ($query) use ($warehouseId) {
                $query->where('warehouseId', $warehouseId);
            })
            ->when($billerId, function ($query) use ($billerId) {
                $query->where('createdById', $billerId);
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('notes', 'like', "%{$search}%")
                        ->orWhere('reasonCode', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                $query->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            })
            ->when($fromDate && !$toDate, function ($query) use ($fromDate) {
                $query->whereDate('created_at', '>=', Carbon::parse($fromDate)->toDateString());
            })
            ->when(!$fromDate && $toDate, function ($query) use ($toDate) {
                $query->whereDate('created_at', '<=', Carbon::parse($toDate)->toDateString());
            })
            ->orderByDesc('created_at')
            ->paginate($pageSize);

        $data->getCollection()->transform(function ($item) use ($lang) {
            $product = $item->product;
            $warehouse = $item->warehouse;

            $reason = AdjustmentReason::where(
                'code',
                $item->reasonCode
            )->first();

            $biller = Waiter::find($item->createdById);

            /*
            |--------------------------------------------------------------------------
            | Product
            |--------------------------------------------------------------------------
            */

            $item->productName = $lang == "km" && !empty($product->nameKm) ? $product->nameKm : $product?->name;
            $item->productId = $product?->id;
            $item->productCode = $product?->sku;

            /*
            |--------------------------------------------------------------------------
            | Variant
            |--------------------------------------------------------------------------
            */

            $item->variantName = '';

            if ($product && $item->variantId) {
                $variant = $product->variations()
                    ->with([
                        'color',
                        'shape',
                        'size',
                        'carat',
                    ])
                    ->find($item->variantId);

                if ($variant) {
                    $variantNames = [];

                    if ($variant->color) {
                        $variantNames[] = $variant->color->name;
                    }

                    if ($variant->shape) {
                        $variantNames[] = $variant->shape->name;
                    }

                    if ($variant->size) {
                        $variantNames[] = $variant->size->name;
                    }

                    if ($variant->carat) {
                        $variantNames[] = $variant->carat->name;
                    }

                    $item->variantName = implode(' ', $variantNames);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Warehouse
            |--------------------------------------------------------------------------
            */

            $item->warehouseName = $warehouse?->name;

            /*
            |--------------------------------------------------------------------------
            | Adjustment
            |--------------------------------------------------------------------------
            */

            $item->adjustmentType =
                ($lang == "km" && !empty($reason?->nameKm) ? $reason?->nameKm : $reason?->name) ?? $item->reasonCode;

            $item->quantity = (float) $item->quantity;

            /*
            |--------------------------------------------------------------------------
            | Biller
            |--------------------------------------------------------------------------
            */

            $item->billerName = $biller
                ? trim(
                    $biller->firstName . ' ' . $biller->lastName
                )
                : 'Unknown';

            /*
            |--------------------------------------------------------------------------
            | Date / Time
            |--------------------------------------------------------------------------
            */

            $item->adjustmentDate = Carbon::parse(
                $item->created_at
            )->format('Y-m-d');

            $item->adjustmentTime = Carbon::parse(
                $item->created_at
            )->format('H:i:s');

            $item->adjustmentDateTime = Carbon::parse(
                $item->created_at
            )->format('Y-m-d H:i A');

            /*
            |--------------------------------------------------------------------------
            | Product Image
            |--------------------------------------------------------------------------
            */

            $productImages = json_decode(
                $product?->images ?? '[]',
                true
            );

            $item->productImage = (
                is_array($productImages) &&
                isset($productImages[0])
            )
                ? $productImages[0]
                : '';

            /*
            |--------------------------------------------------------------------------
            | Hide relations / internal fields
            |--------------------------------------------------------------------------
            */

            $item->makeHidden([
                'product',
                'warehouse',
                'reasonCode',
                'createdById',
            ]);

            return $item;
        });

        return response()->json($data, 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "fromDate",
                "toDate",
                "warehouseId",
                "billerId"
            ]);

            return $this->excel->download(
                new AdjustmentReportExcel($filters),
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
        $billers = Waiter::where("isActive", true)->get();
        $billers->each(function ($query) {
            $query->value = $query->userId;
            $query->label = $query->firstName . ' ' . $query->lastName;
            $query->id = $query->userId;
        });

        $warehouses = Warehouse::where("isActive", true)->get();
        $warehouses->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "billers" => $billers,
                "warehouses" => $warehouses
            ]
        ], 200);
    }
}
