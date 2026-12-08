<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\Carat;
use App\Models\Color;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\Store;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use App\Helpers\ActivityLogger;

class StockAdjustmentController extends Controller
{
    private function _resolveWarehouseId()
    {
        $warehouseId = request("warehouseId");
        if (!empty($warehouseId)) {
            return $warehouseId;
        }
        $firstWarehouse = Warehouse::where("isActive", true)->orderBy("ordering", "asc")->first();
        return $firstWarehouse ? $firstWarehouse->id : 1;
    }

    public function index(Request $request)
    {
        $search = request("query", "");
        $warehouseId = $this->_resolveWarehouseId();
        $storeId = request("storeId");

        $data = Product::where(function ($query) use ($search) {
            $query->where("name", "LIKE", "%$search%")
                ->orWhere("sku", "LIKE", "%$search%");
        })->select("id", "sku", "name", "images", "qty")->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function ($query) use ($warehouseId, $storeId) {
            $images = json_decode($query->images);
            $query->imgPreview = count($images) > 0 ? $images[0] : null;
            $query->isChild = false;
            $query->qty = Stock::when($storeId, fn($q) => $q->where("storeId", $storeId))
                ->where("warehouseId", $warehouseId)
                ->where("productId", $query->id)
                ->sum("quantity");
            $variations = ProductVariation::where("productId", $query->id)->orderBy("id", "asc")->get();
            $variations->each(function ($query1) use ($query, $warehouseId, $storeId) {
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
                $query1->name = implode(", ", $names);
                $query1->isChild = true;
                $query1->qty = Stock::when($storeId, fn($q) => $q->where("storeId", $storeId))
                    ->where("warehouseId", $warehouseId)
                    ->where("productId", $query->id)
                    ->where("variantId", $query1->id)
                    ->sum("quantity");
            });
            if (count($variations) > 0) {
                $query->children = $variations;
            }
        });

        return response()->json($data, 200);
    }

    public function show(Request $request)
    {
        $warehouseId = $this->_resolveWarehouseId();
        $storeId = request("storeId");

        $model = Product::findOrFail($request->id);
        $images = json_decode($model->images);
        $model->imgPreview = count($images) > 0 ? $images[0] : null;
        $model->qty = Stock::when($storeId, fn($q) => $q->where("storeId", $storeId))
            ->where("warehouseId", $warehouseId)
            ->where("productId", $model->id)
            ->sum("quantity");
        $names = [];
        $variation = ProductVariation::where("id", $request->variantId)->first();
        if ($variation) {
            $color = Color::where("id", $variation->colorId)->first();
            if ($color) {
                array_push($names, $color->name);
            }
            $shape = Shape::where("id", $variation->shapeId)->first();
            if ($shape) {
                array_push($names, $shape->name);
            }
            $size = Size::where("id", $variation->sizeId)->first();
            if ($size) {
                array_push($names, $size->name);
            }
            $carat = Carat::where("id", $variation->caratId)->first();
            if ($carat) {
                array_push($names, $carat->name);
            }
            $variation->name = implode(", ", $names);
            $variation->qty = Stock::when($storeId, fn($q) => $q->where("storeId", $storeId))
                ->where("warehouseId", $warehouseId)
                ->where("productId", $model->id)
                ->where("variantId", $variation->id)
                ->sum("quantity");
        }
        $model->variation = $variation;

        return response()->json([
            'message' => 'Get Product detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $adjustReason = AdjustmentReason::select("id", "name", "nameKm")->get();
        $adjustReason->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name . " ( " . $query->nameKm . " )";
        });
        $warehouseList = Warehouse::where("isActive", true)->orderBy("ordering", "asc")->get();
        return response()->json([
            "status" => "success",
            "data" => [
                "adjustReasonList" => $adjustReason,
                "warehouseList" => $warehouseList
            ]
        ], 200);
    }

    public function store(Request $request)
    {
        $warehouseId = $this->_resolveWarehouseId();
        $variantId = !empty($request->variantId) ? $request->variantId : null;
        $adjustReason = AdjustmentReason::find($request->reason);
        $adjustQty = $adjustReason->isNegative ? -request("quantity", 0) : request("quantity", 0);

        $stockQuery = Stock::where("warehouseId", $warehouseId)
            ->where("productId", $request->productId);
        if ($variantId) {
            $stockQuery->where("variantId", $variantId);
        } else {
            $stockQuery->whereNull("variantId");
        }
        $stock = $stockQuery->first();

        if ($stock) {
            $stock->quantity = (float) $stock->quantity + $adjustQty;
            $stock->save();
        } else {
            $resolvedStoreId = request("storeId") ?: (Store::where("warehouseId", $warehouseId)->value("id") ?? 1);
            $stock = Stock::create([
                "createById" => auth()->user()->id,
                "storeId" => $resolvedStoreId,
                "warehouseId" => $warehouseId,
                "productId" => $request->productId,
                "variantId" => $variantId,
                "quantity" => $adjustQty,
                'costSnapshot' => 0.0
            ]);
        }

        InventoryTransaction::create([
            "productId" => $request->productId,
            "variantId" => $variantId,
            "warehouseId" => $warehouseId,
            "type" => "adjustment",
            "quantity" => $adjustQty,
            "costSnapshot" => 0.0,
            "referenceId" => $stock->id,
            "reasonCode" => $adjustReason->code,
            "notes" => request("notes") ?? request("note"),
            "createdById" => auth()->user()->id,
        ]);
        ActivityLogger::log('create', 'StockAdjustment', 'Create Stock Adjustment: '.$stock->id, null, $request->all());
        return response()->json([
            'message' => 'Save record is successfully.',
            'status' => 'success'
        ], 200);
    }
}
