<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\Carat;
use App\Models\Color;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\PurchaseOrderItem;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Store;
use App\Models\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class StockTransferController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = StockTransfer::orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function ($query) {
            $fromWarehouse = Warehouse::find($query->fromWarehouseId);
            $query->fromWarehouse = $fromWarehouse ? $fromWarehouse->name : "Unknown";
            $toWarehouse = Warehouse::find($query->toWarehouseId);
            $query->toWarehouse = $toWarehouse ? $toWarehouse->name : "unknown";
            $query->date = Carbon::parse($query->created_at)->format("D, d M Y H:i A");
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            "fromWarehouseId" => "required",
            "toWarehouseId" => "required",
            "products" => "required",
            "qtyTransfer" => "required|integer|min:1"
        ]);

        $dataForm = [
            "fromWarehouseId" => request("fromWarehouseId"),
            "toWarehouseId" => request("toWarehouseId"),
            "qtyTransfer" => request("qtyTransfer", 0),
            "noProductTransfer" => request("noProductTransfer", 0),
            "transferRef" => "ST" . str_pad(auth()->user()->id, 3, '0', STR_PAD_LEFT) . time()
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        foreach (request("products", []) as $key => $value) {
            $variantId = !empty($value["variantId"]) ? $value["variantId"] : null;
            StockTransferItem::create(
                [
                    'stockTransferId' => $result->id,
                    'productId' => $value["productId"],
                    'variantId' => $variantId,
                    'quantityTransfer' => $value["quantityTransfer"]
                ]
            );

            $stockOutQuery = Stock::where("warehouseId", request("fromWarehouseId"))
                ->where("productId", $value["productId"]);
            if ($variantId) {
                $stockOutQuery->where("variantId", $variantId);
            } else {
                $stockOutQuery->whereNull("variantId");
            }
            $stockOut = $stockOutQuery->first();

            if ($stockOut) {
                $stockOut->quantity = (float) $stockOut->quantity - $value["quantityTransfer"];
                $stockOut->save();
            } else {
                $fromStoreId = Store::where("warehouseId", request("fromWarehouseId"))->value("id") ?? 1;
                $stockOut = Stock::create([
                    "createById" => auth()->user()->id,
                    "storeId" => $fromStoreId,
                    "warehouseId" => request("fromWarehouseId"),
                    "productId" => $value["productId"],
                    "variantId" => $variantId,
                    "quantity" => -$value["quantityTransfer"],
                    'costSnapshot' => 0.0
                ]);
            }

            InventoryTransaction::create([
                "productId" => $value["productId"],
                "variantId" => $variantId,
                "warehouseId" => request("fromWarehouseId"),
                "type" => "transfer_out",
                "quantity" => -$value["quantityTransfer"],
                "costSnapshot" => $stockOut->costSnapshot,
                "referenceId" => $result->id,
                "reasonCode" => null,
                "notes" => "Transfer Out",
                "createdById" => auth()->user()->id,
            ]);

            $stockInQuery = Stock::where("warehouseId", request("toWarehouseId"))
                ->where("productId", $value["productId"]);
            if ($variantId) {
                $stockInQuery->where("variantId", $variantId);
            } else {
                $stockInQuery->whereNull("variantId");
            }
            $stockIn = $stockInQuery->first();

            if ($stockIn) {
                $stockIn->quantity = (float) $stockIn->quantity + $value["quantityTransfer"];
                $stockIn->save();
            } else {
                $toStoreId = Store::where("warehouseId", request("toWarehouseId"))->value("id") ?? 1;
                $stockIn = Stock::create([
                    "createById" => auth()->user()->id,
                    "storeId" => $toStoreId,
                    "warehouseId" => request("toWarehouseId"),
                    "productId" => $value["productId"],
                    "variantId" => $variantId,
                    "quantity" => $value["quantityTransfer"],
                    'costSnapshot' => 0.0
                ]);
            }

            InventoryTransaction::create([
                "productId" => $value["productId"],
                "variantId" => $value["variantId"],
                "warehouseId" => request("toWarehouseId"),
                "type" => "transfer_in",
                "quantity" => $value["quantityTransfer"],
                "costSnapshot" => $stockIn->costSnapshot,
                "referenceId" => $result->id,
                "reasonCode" => null,
                "notes" => "Transfer In",
                "createdById" => auth()->user()->id,
            ]);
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
        $model = StockTransfer::findOrFail($request->id);

        return response()->json([
            'message' => 'Get StockTransfer detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $warehouseList = Warehouse::where("isActive", true)->get();
        $warehouseList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "warehouseList" => $warehouseList
            ]
        ], 200);
    }

    public function productSearch(Request $request)
    {
        $search = request('query', "");

        $data = Product::select("id", "name", "productType", "sku")
            ->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%$search%")
                    ->orWhere('sku', 'LIKE', "%$search%");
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
                    $query1->label = implode(", ", $names);
                    $query1->value = implode("|", [$query1->productId, $query1->id]);
                });
                $query->options = $variations;
            } else {
                $query->value = $query->id;
            }
        });

        return response()->json([
            "status" => "success",
            "data" => $data
        ], 200);
    }

    public function showProductSelect(Request $request)
    {
        $ids = explode("|", request("select", ""));
        $warehouseId = request("warehouseId") ?: 1;
        $model = Product::findOrFail($ids[0]);
        $images = json_decode($model->images);
        $model->imgPreview = count($images) > 0 ? $images[0] : null;
        $model->qty = Stock::where("warehouseId", $warehouseId)->where("productId", $model->id)->sum("quantity");
        if (count($ids) > 1) {
            $productVariation = ProductVariation::where("id", $ids[1])->where("productId", $ids[0])->first();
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
            $productVariation->label = implode(", ", $names);
            $productVariation->qty = Stock::where("warehouseId", $warehouseId)->where("productId", $model->id)->where("variantId", $productVariation->id)->sum("quantity");
            $model->variation = $productVariation;
            $model->sku = $productVariation->sku;
        } else {
            $model->variation = null;
        }

        return response()->json([
            'message' => 'Get PurchaseOrder detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = StockTransfer::findOrFail($id);
        ActivityLogger::log('delete', 'StockTransfer', 'Delete Stock Transfer: '.$model->transferNumber, $model->toArray(), null);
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
                $model = StockTransfer::find($id);
                ActivityLogger::log('update', 'StockTransfer', 'Update Stock Transfer: '.$model->transferNumber, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                $model = StockTransfer::create($data);
                ActivityLogger::log('create', 'StockTransfer', 'Create Stock Transfer: '.$model->transferNumber, null, $data);
                return $model;
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
