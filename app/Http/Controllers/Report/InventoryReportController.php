<?php

namespace App\Http\Controllers\Report;

use App\Exports\InventoryReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\Store;
use App\Models\Carat;
use App\Models\Color;
use App\Models\Shape;
use App\Models\Size;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class InventoryReportController extends Controller
{

    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = $request->query('query', '');
        $storeId = $request->query('storeId');
        $fromDate = $request->query('fromDate');
        $toDate = $request->query('toDate');
        $categoryId = $request->query('categoryId');
        $warehouseId = $request->query('warehouseId');

        $pageSize = $request->query('pageSize', 10);
        $isStoreFiltered = !empty($storeId) || !empty($warehouseId);

        $stockQtyScope = function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
            $q->when($storeId, function ($q) use ($storeId) {
                $q->where('storeId', $storeId);
            });

            $q->when($warehouseId, function ($q) use ($warehouseId) {
                $q->where('warehouseId', $warehouseId);
            });

            $q->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                $q->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            });
        };

        $latestStockBindings = [];
        $latestStockWhere = 'stocks.productId = products.id';
        if ($storeId) {
            $latestStockWhere .= ' AND stocks.storeId = ?';
            $latestStockBindings[] = (int) $storeId;
        }
        if ($warehouseId) {
            $latestStockWhere .= ' AND stocks.warehouseId = ?';
            $latestStockBindings[] = (int) $warehouseId;
        }

        $data = Product::select('products.*')
            ->selectRaw(
                "GREATEST(COALESCE((SELECT MAX(stocks.updated_at) FROM stocks WHERE {$latestStockWhere}), '1970-01-01 00:00:00'), COALESCE(products.updated_at, products.created_at, '1970-01-01 00:00:00')) as latest_updated_at",
                $latestStockBindings
            )
            ->with([
                'category',
                'color',
                'shape',
                'size',
                'carat',

                'variations' => function ($query) use ($stockQtyScope) {
                    $query->with([
                        'color',
                        'shape',
                        'size',
                        'carat',
                    ]);

                    $query->withSum([
                        'stocks as available_quantity' => $stockQtyScope,
                    ], 'quantity');
                },
            ])
            ->when($categoryId, function ($q) use ($categoryId) {
                $q->where('categoryId', $categoryId);
            })
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->where(function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                $bindings = [];
                $cond = 's.productId = products.id';
                if ($storeId) {
                    $cond .= ' AND s.storeId = ?';
                    $bindings[] = (int) $storeId;
                }
                if ($warehouseId) {
                    $cond .= ' AND s.warehouseId = ?';
                    $bindings[] = (int) $warehouseId;
                }
                if ($fromDate && $toDate) {
                    $cond .= ' AND s.created_at BETWEEN ? AND ?';
                    $bindings[] = Carbon::parse($fromDate)->startOfDay()->toDateTimeString();
                    $bindings[] = Carbon::parse($toDate)->endOfDay()->toDateTimeString();
                }
                $q->whereRaw("(SELECT COALESCE(SUM(s.quantity), 0) FROM stocks s WHERE {$cond}) > 0", $bindings);
            })
            ->withSum([
                'stocks as available_quantity' => $stockQtyScope,
            ], 'quantity')
            ->orderByDesc('latest_updated_at')
            ->orderByDesc('products.id')
            ->paginate($pageSize);

        /*
        |--------------------------------------------------------------------------
        | Flatten current page
        |--------------------------------------------------------------------------
        */

        $items = collect();

        foreach ($data->getCollection() as $product) {

            $images = json_decode(
                $product->images,
                true
            );

            $productImage = $images[0] ?? '';

            /*
            |--------------------------------------------------------------------------
            | VARIANT PRODUCT
            |--------------------------------------------------------------------------
            */

            if ($product->productType === 'VARIANT_PRODUCT') {

                foreach ($product->variations as $variation) {
                    $variationQty = (float) ($variation->available_quantity ?? 0);
                    if ($variationQty <= 0) {
                        continue;
                    }

                    $item = clone $product;

                    $item->unsetRelation('variations');

                    /*
                    | Product information
                    */

                    $item->categoryName =
                        optional($product->category)->title ?? '';

                    $item->productImage =
                        $productImage;

                    $item->name =
                        $product->name;

                    $item->sku =
                        $product->sku;

                    $item->productType =
                        $product->productType;

                    /*
                    | Variation
                    */

                    $item->variationId =
                        $variation->id;

                    $item->variation =
                        $variation;

                    /*
                    | Color
                    */

                    $item->colorId =
                        $variation->colorId;

                    $item->colorName =
                        optional($variation->color)->name ?? '';

                    $item->color =
                        $variation->color;

                    /*
                    | Shape
                    */

                    $item->shapeId =
                        $variation->shapeId;

                    $item->shapeName =
                        optional($variation->shape)->name ?? '';

                    $item->shape =
                        $variation->shape;

                    /*
                    | Size
                    */

                    $item->sizeId =
                        $variation->sizeId;

                    $item->sizeName =
                        optional($variation->size)->name ?? '';

                    $item->size =
                        $variation->size;

                    /*
                    | Carat
                    */

                    $item->caratId =
                        $variation->caratId;

                    $item->caratName =
                        optional($variation->carat)->name ?? '';

                    $item->carat =
                        $variation->carat;

                    /*
                    | Variation stock
                    */

                    $item->available_quantity =
                        $variation->available_quantity ?? 0;

                    $items->push($item);
                }

                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | SINGLE PRODUCT
            |--------------------------------------------------------------------------
            */

            $product->categoryName =
                optional($product->category)->title ?? '';

            $product->productImage =
                $productImage;

            /*
            | Do not return variation
            */

            $product->variation = null;

            $product->variationId = null;

            /*
            | Color
            */

            $product->colorName =
                optional($product->color)->name ?? '';

            /*
            | Shape
            */

            $product->shapeName =
                optional($product->shape)->name ?? '';

            /*
            | Size
            */

            $product->sizeName =
                optional($product->size)->name ?? '';

            /*
            | Carat
            */

            $product->caratName =
                optional($product->carat)->name ?? '';

            /*
            | Stock
            */

            $product->available_quantity =
                $product->available_quantity ?? 0;

            $items->push($product);
        }

        /*
        |--------------------------------------------------------------------------
        | Replace current page collection
        |--------------------------------------------------------------------------
        */

        $data->setCollection(
            $items->values()
        );

        return response()->json(
            $data,
            200
        );
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "storeId",
                "fromDate",
                "toDate",
                "warehouseId",
                "categoryId"
            ]);

            return $this->excel->download(
                new InventoryReportExcel($filters),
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

        $category = Category::where("isActive", true)->get();
        $category->each(function ($query) {
            $query->value = $query->id;
            $query->label = "{$query->title}";
        });

        $warehouse = Warehouse::where("isActive", true)->get();
        $warehouse->each(function ($query) {
            $query->value = $query->id;
            $query->label = "{$query->name}";
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $stores,
                "categories" => $category,
                "warehouses" => $warehouse
            ]
        ], 200);
    }
}
