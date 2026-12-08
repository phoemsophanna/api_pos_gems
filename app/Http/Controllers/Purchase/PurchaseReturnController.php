<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\Carat;
use App\Models\Color;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class PurchaseReturnController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = PurchaseOrder::where("totalQtyReturned", ">", 0)->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function ($query) {
            $supplier = Supplier::where("id", $query->supplierId)->first();
            $query->supplierName = $supplier ? $supplier->name : "";
            $query->orderDate = Carbon::parse($query->orderDate)->format("D, d M Y") . " - " . Carbon::parse($query->created_at)->format("H:i A");
            $query->grandTotal = '$' . number_format($query->grandTotal, 2, '.', ',');
            $query->payAmount = '$' . number_format($query->payAmount, 2, '.', ',');
            $query->dueAmount = '$' . number_format($query->dueAmount, 2, '.', ',');
            $query->paymentStatus = $query->dueAmount > 0 ? ($query->payAmount > 0 ? "Overdue" : "Unpaid") : "Paid";
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            'storeId' => request('storeId'),
            'supplierId' => request('supplierId'),
            'warehouseId' => request('warehouseId'),
            'poNumber' => request('poNumber') == 'auto' ? $this->generateSku() : request('poNumber'),
            'orderDate' => Carbon::parse(request("orderDate"))->addDay(1)->toDate(),
            'expectedDeliveryDate' => request("expectedDeliveryDate") ? Carbon::parse(request("expectedDeliveryDate"))->addDay(1)->toDate() : null,
            'actualDeliveryDate' => request("actualDeliveryDate") ? Carbon::parse(request("actualDeliveryDate"))->addDay(1)->toDate() : null,
            'notes' => request('notes'),
            'internalNotes' => request('internalNotes'),
            'status' => request('status', 'draft'),
            'totalAmount' => request('totalAmount', 0.0),
            'totalTax' => request('totalTax', 0.0),
            'totalDiscount' => request('totalDiscount', 0.0),
            'shippingCost' => request('shippingCost', 0.0),
            'grandTotal' => request('grandTotal', 0.0),
            'totalQtyReturned' => request('totalQtyReturned', 0),
            'createdBy' => $request->id ? null : auth()->user()->id,
            'updatedBy' => $request->id ? auth()->user()->id : null,
            'payAmount' => 0,
            'dueAmount' => 0
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        foreach (request("products", []) as $key => $value) {
            PurchaseOrderItem::updateOrCreate(
                ["id" => $value["id"] ? $value["id"] : null],
                [
                    'purchaseOrderId' => $result->id,
                    'productId' => $value["productId"],
                    'variantId' => $value["variantId"],
                    'quantityOrdered' => 0,
                    'quantityReceived' => 0,
                    'quantityReturned' => $value["quantityReturned"],
                    'purchaseCost' => 0,
                    'unitCost' => $value["unitCost"],
                    'subtotal' => $value["subtotal"],
                    'taxRate' => 0,
                    'taxAmount' => 0,
                    'discountAmount' => 0,
                    'notes' => request('notes')
                ]
            );
        }

        return response()->json([
            'message' => 'Save record is successfully.',
            'status' => 'success'
        ], 200);
    }

    public function updateStatus(Request $request)
    {
        try {
            $purchaseOrder = PurchaseOrder::find($request->id);
            if ($request->status == 'sent') {
                $purchaseOrder->status = 'sent';
                $purchaseOrder->save();
            }
            if ($request->status == 'confirmed') {
                $purchaseOrder->status = 'confirmed';
                $purchaseOrder->save();
            }
            if ($request->status == 'received') {
                $purchaseOrder->status = 'received';
                $purchaseOrder->save();
            }
            if ($request->status == 'cancelled') {
                $purchaseOrder->status = 'cancelled';
                $purchaseOrder->save();
            }
            if ($request->status == 'returned') {
                $purchaseOrder->status = 'returned';
                $purchaseOrder->save();
                $items = PurchaseOrderItem::where("purchaseOrderId", $request->id)->get();
                $itemArr = [];
                foreach ($items as $key => $item) {
                    array_push($itemArr, $item);
                    $stock = Stock::where("storeId", $purchaseOrder->storeId)->where("warehouseId", $purchaseOrder->warehouseId)->where("productId", $item->productId)->where("variantId", $item->variantId)->first();
                    if ($stock) {
                        $stock->quantity = $stock->quantity - $item->quantityReturned;
                        $stock->costSnapshot = $item->unitCost;
                        $stock->save();
                    } else {
                        $stock = Stock::create([
                            "createById" => auth()->user()->id,
                            "storeId" => $purchaseOrder->storeId,
                            "warehouseId" => $purchaseOrder->warehouseId,
                            "productId" => $item->productId,
                            "variantId" => $item->variantId,
                            "quantity" => $item->quantityReceived,
                            'costSnapshot' => $item->unitCost
                        ]);
                    }

                    InventoryTransaction::create([
                        "productId" => $item->productId,
                        "variantId" => $item->variantId,
                        "warehouseId" => $purchaseOrder->warehouseId,
                        "type" => "return",
                        "quantity" => -$item->quantityReturned,
                        "costSnapshot" => $item->unitCost,
                        "referenceId" => $request->id,
                        "reasonCode" => null,
                        "notes" => $purchaseOrder->notes,
                        "createdById" => auth()->user()->id,
                    ]);
                }
            }
            ActivityLogger::log('update', 'PurchaseReturn', 'Update Purchase Return: '.$purchaseOrder->poNumber, $purchaseOrder->toArray(), $request->all());
            return response()->json([
                'message' => 'Save record is successfully.',
                'status' => 'success'
            ], 200);
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }
    }

    public function generateSku()
    {
        $year = date('y');
        $prefix = "P{$year}";

        $latest = PurchaseOrder::where('poNumber', 'like', $prefix . '%')->orderBy('poNumber', 'desc')->first();

        $nextNumber = $latest ? ((int) substr($latest->poNumber, -6)) + 1 : 1;

        $poNumber = $prefix . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);

        return $poNumber;
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $model = PurchaseOrder::findOrFail($request->id);
        $orderItems = PurchaseOrderItem::where("purchaseOrderId", $request->id)->orderBy("id", "asc")->get();
        $products = [];
        foreach ($orderItems as $key => $value) {
            $product = Product::find($value->productId);
            $images = json_decode($product->images);
            $product->imgPreview = count($images) > 0 ? $images[0] : null;
            $product->qty = Stock::where("storeId", $model->storeId)->where("warehouseId", $model->warehouseId)->where("productId", $product->id)->sum("quantity");

            if ($value->variantId) {
                $productVariation = ProductVariation::where("id", $value->variantId)->where("productId", $value->productId)->first();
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
                $productVariation->qty = Stock::where("storeId", $model->storeId)->where("warehouseId", $model->warehouseId)->where("productId", $product->id)->where("variantId", $productVariation->id)->sum("quantity");
                $product->variation = $productVariation;
                $product->sku = $productVariation->sku;
            } else {
                $product->variation = null;
            }
            array_push($products, [
                "product" => $product,
                "id" => $value->id,
                "quantityReturned" => (float) $value->quantityReturned,
                "unitCost" => (float) $value->unitCost,
                "subtotal" => (float) $value->subtotal
            ]);
        }

        $model->products = $products;
        $model->supplier = Supplier::find($model->supplierId);
        $model->warehouse = Warehouse::find($model->warehouseId);
        $model->orderDateFormat = Carbon::parse($model->orderDate)->format("D, d M Y") . " - " . Carbon::parse($model->created_at)->format("H:i A");

        return response()->json([
            'message' => 'Get PurchaseOrder detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $supplierList = Supplier::where("isActive", true)->get();
        $supplierList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $warehouseList = Warehouse::where("isActive", true)->get();
        $warehouseList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $storeList = Store::where("isActive", true)->get();
        $storeList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $defaultStore = Store::where("isDefault", true)->first();
        $defaultWarehouse = Warehouse::where("isDefault", true)->first();

        return response()->json([
            "status" => "success",
            "data" => [
                "supplierList" => $supplierList,
                "warehouseList" => $warehouseList,
                "storeList" => $storeList,
                "defaultStore" => $defaultStore ? $defaultStore->id : null,
                "defaultWarehouse" => $defaultWarehouse ? $defaultWarehouse->id : null,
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
        $model = Product::findOrFail($ids[0]);
        $images = json_decode($model->images);
        $model->imgPreview = count($images) > 0 ? $images[0] : null;
        $model->qty = Stock::where("storeId", request("storeId", 1))->where("warehouseId", request("warehouseId", 1))->where("productId", $model->id)->sum("quantity");
        $model->costPrice = Stock::where("storeId", request("storeId", 1))->where("warehouseId", request("warehouseId", 1))->where("productId", $model->id)->sum("costSnapshot");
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
            $productVariation->qty = Stock::where("storeId", request("storeId", 1))->where("warehouseId", request("warehouseId", 1))->where("productId", $model->id)->where("variantId", $productVariation->id)->sum("quantity");
            $productVariation->costPrice = Stock::where("storeId", request("storeId", 1))->where("warehouseId", request("warehouseId", 1))->where("productId", $model->id)->where("variantId", $productVariation->id)->sum("costSnapshot");
            $productVariation->label = implode(", ", $names);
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
        $model = PurchaseOrder::findOrFail($id);
        ActivityLogger::log('delete', 'PurchaseReturn', 'Delete Purchase Return: '.$model->poNumber, $model->toArray(), null);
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
                $model = PurchaseOrder::find($id);
                ActivityLogger::log('update', 'PurchaseReturn', 'Update Purchase Return: '.$model->poNumber, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'PurchaseReturn', 'Create Purchase Return: '.$data['poNumber'], null, $data);
                return PurchaseOrder::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
