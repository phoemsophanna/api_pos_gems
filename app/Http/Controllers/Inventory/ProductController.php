<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Carat;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\Store;
use App\Models\SubCategory;
use App\Models\ExtraProduct;
use App\Models\InventoryTransaction;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseProduct;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Warranty;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use App\Helpers\ActivityLogger;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = request("query", "");

        $data = Product::where(function ($query) use ($search) {
            $query->where("name", "LIKE", "%$search%")
                ->orWhere("sku", "LIKE", "%$search%");
        })->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function ($query) {
            $category = Category::where('id', $query->categoryId)->first();
            $query->category = $category ? $category->title : "";
            $brand = Brand::where('id', $query->brandId)->first();
            $query->brand = $brand ? $brand->title : "";
            $unit = Unit::where('id', $query->unitId)->first();
            $query->unit = $unit ? $unit->appr : "";
            $images = json_decode($query->images);
            $query->imgPreview = count($images) > 0 ? $images[0] : null;
            $createBy = User::where("id", $query->createById)->first();
            $query->createBy = $createBy;
            $query->qty = Stock::where("productId", $query->id)->sum("quantity");
            // $query->qty = Stock::where("storeId", request("storeId", 1))->where("warehouseId", request("warehouseId", 1))->where("productId", $query->id)->sum("quantity");
        });

        return response()->json($data, 200);
    }

    /**
     * Product a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $images = $request->images ? json_encode($request->images) : json_encode([]);
        $isNew = empty($request->id);
        $purchaseInput = $request->input("purchase");
        $resolvedStoreId = request("storeId") ?: ($purchaseInput["storeId"] ?? null);
        $resolvedWarehouseId = request("warehouseId") ?: ($purchaseInput["warehouseId"] ?? null);
        if (!$resolvedWarehouseId && $resolvedStoreId) {
            $storeObj = Store::find($resolvedStoreId);
            $resolvedWarehouseId = $storeObj ? $storeObj->warehouseId : null;
        }

        $dataForm = [
            "createById" => auth()->user()->id,
            "storeId" => $resolvedStoreId,
            "warehouseId" => $resolvedWarehouseId,
            "name" => request("name"),
            "nameKm" => request("nameKm"),
            "slug" => request("slug"),
            "sku" => request("sku"),
            "sellingType" => request("sellingType"),
            "categoryId" => request("categoryId"),
            "subcategoryId" => request("subcategoryId"),
            "brandId" => request("brandId"),
            "unitId" => request("unitId"),
            "barcodeSymbology" => "C128",
            "itemCode" => request("sku"),
            "description" => request("description"),
            "descriptionKm" => request("descriptionKm"),
            "qty" => request("qty", 0),
            "price" => request("price", 0.0),
            "discountType" => request("discountType", "PERCENTAGE"),
            "discountValue" => request("discountValue", 0.0),
            "qtyAlert" => request("qtyAlert", 0),
            "images" => $images,
            "isWarranties" => request("isWarranties", false),
            "isManufacturer" => request("isManufacturer", false),
            "isExpiry" => request("isExpiry", false),
            "warrantyId" => request("warrantyId"),
            "manufacturer" => request("manufacturer"),
            "manufacturerDate" => Carbon::parse(request("manufacturerDate"))->toDate(),
            "expiryOn" => Carbon::parse(request("expiryOn"))->toDate(),
            "ordering" => request("ordering", 0),
            "isActive" => request("isActive", true),
            "productType" => count(request("variations", [])) > 0 ? "VARIANT_PRODUCT" : "SINGLE_PRODUCT",
            "colorId" => request("colorId", null),
            "shapeId" => request("shapeId", null),
            "sizeId" => request("sizeId", null),
            "caratId" => request("caratId", null)
        ];

        DB::beginTransaction();
        try {
            $result = $this->_onSave($request->id, $dataForm);

            if (!$result) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Save record is failed.',
                    'status' => 'failed'
                ], 200);
            }

            if (!$resolvedStoreId) {
                $mainStore = Store::where('isDefault', true)->first() ?? Store::where('isActive', true)->first();
                $defaultStoreId = $mainStore ? $mainStore->id : 1;
                $defaultWarehouseId = $resolvedWarehouseId ?: ($mainStore && $mainStore->warehouseId ? $mainStore->warehouseId : 1);
            } else {
                $defaultStoreId = $resolvedStoreId;
                $defaultWarehouseId = $resolvedWarehouseId ?: 1;
            }

            if (count(request("variations", [])) === 0) {
                $exitedProductStock = Stock::where("storeId", $defaultStoreId)
                    ->where("warehouseId", $defaultWarehouseId)
                    ->where("productId", $result->id)
                    ->whereNull("variantId")
                    ->first();
                if (!$exitedProductStock) {
                    Stock::create([
                        "createById" => auth()->user()->id,
                        "storeId" => $defaultStoreId,
                        "warehouseId" => $defaultWarehouseId,
                        "productId" => $result->id,
                        "variantId" => null,
                        "quantity" => 0,
                        'costSnapshot' => 0.0
                    ]);
                }
            }

            $exitedIds = [];
            foreach (request("variations", []) as $key => $value) {
                if ($value["id"]) {
                    array_push($exitedIds, $value["id"]);
                }
            }

            $notExitedProductVariations = ProductVariation::where("productId", $result->id)->whereNotIn("id", $exitedIds)->get();
            if (count($notExitedProductVariations) > 0) {
                foreach ($notExitedProductVariations as $key => $productVariation) {
                    $exitedStock = Stock::where("productId", $result->id)
                        ->where("variantId", $productVariation->id)
                        ->where("quantity", ">", 0)
                        ->first();
                    if ($exitedStock) {
                        DB::rollBack();
                        return response()->json([
                            'message' => 'Variation is already has stock. Cannot remove product variation.',
                            'status' => 'failed'
                        ], 200);
                    }
                    Stock::where("productId", $result->id)->where("variantId", $productVariation->id)->delete();
                    ProductVariation::where("productId", $result->id)->where("id", $productVariation->id)->delete();
                }
            }

            $createdVariations = [];
            foreach (request("variations", []) as $key => $value) {
                $productVariation = ProductVariation::updateOrCreate(
                    ["id" => $value["id"] ? $value["id"] : null],
                    [
                        "productId" => $result->id,
                        "colorId" => $value['colorId'] ?: null,
                        "shapeId" => $value['shapeId'] ?: null,
                        "sizeId" => $value['sizeId'] ?: null,
                        "caratId" => $value['caratId'] ?: null,
                        "sku" => $value['sku'],
                        "qty" => $value['qty'] ?: 0,
                        "price" => $value['price'] ?: 0.0,
                        "image" => $value['image'] ?? "",
                    ]
                );
                $createdVariations[$key] = $productVariation;

                $exitedStock = Stock::where("storeId", $defaultStoreId)
                    ->where("warehouseId", $defaultWarehouseId)
                    ->where("productId", $result->id)
                    ->where("variantId", $productVariation->id)
                    ->first();
                if (!$exitedStock) {
                    Stock::create([
                        "createById" => auth()->user()->id,
                        "storeId" => $defaultStoreId,
                        "warehouseId" => $defaultWarehouseId,
                        "productId" => $result->id,
                        "variantId" => $productVariation->id,
                        "quantity" => 0,
                        'costSnapshot' => 0.0
                    ]);
                }
            }

            if ($isNew && is_array($purchaseInput)) {
                $this->_handleProductPurchaseOnCreate($result, $createdVariations, $purchaseInput);
            }

            if (request("extraProductId")) {
                $extra = ExtraProduct::findOrFail(request("extraProductId"));
                if ($extra) {
                    $extra->update([
                        "status" => "created"
                    ]);
                }
            }
            DB::commit();
        } catch (\Throwable $err) {
            Log::error('Product Store Error: ' . $err->getMessage());
            DB::rollBack();
            return response()->json([
                "message" => $err->getMessage() ?: "Save Product Failed",
                "status"  => "failed"
            ], 200);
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
        $model = Product::findOrFail($request->id);
        $model->variations = ProductVariation::where("productId", $request->id)->get();
        $model->images = json_decode($model->images);
        $category = Category::find($model->categoryId);
        $model->categoryTitle = $category ? $category->title : null;
        $subcategory = SubCategory::find($model->subcategoryId);
        $model->subcategoryTitle = $subcategory ? $subcategory->title : null;
        $brand = Brand::find($model->brandId);
        $model->brandTitle = $brand ? $brand->title : null;
        $unit = Unit::find($model->unitId);
        $model->unitTitle = $unit ? $unit->name : null;

        return response()->json([
            'message' => 'Get Product detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $categoryList = Category::where("isActive", true)->get();
        $categoryList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->title;
            $subCategoryList = SubCategory::where("categoryId", $query->id)->where("isActive", true)->get();
            $subCategoryList->each(function ($query) {
                $query->value = $query->id;
                $query->label = $query->title;
            });
            $query->subCategoryList = $subCategoryList;
        });

        $storeList = Store::where("isActive", true)->get();
        $storeList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $warehouseList = Warehouse::where("isActive", true)->get();
        $warehouseList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $brandList = Brand::where("isActive", true)->get();
        $brandList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->title;
        });

        $unitList = Unit::where("isActive", true)->get();
        $unitList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $warrantyList = Warranty::where("isActive", true)->get();
        $warrantyList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $colorList = Color::where("isActive", true)->get();
        $colorList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $shapeList = Shape::where("isActive", true)->get();
        $shapeList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $sizeList = Size::where("isActive", true)->get();
        $sizeList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $caratList = Carat::where("isActive", true)->get();
        $caratList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $supplierList = Supplier::where("isActive", true)->get();
        $supplierList->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "categoryList" => $categoryList,
                "storeList" => $storeList,
                "warehouseList" => $warehouseList,
                "brandList" => $brandList,
                "unitList" => $unitList,
                "warrantyList" => $warrantyList,
                "colorList" => $colorList,
                "shapeList" => $shapeList,
                "sizeList" => $sizeList,
                "caratList" => $caratList,
                "supplierList" => $supplierList,
            ]
        ], 200);
    }

    public function purchaseInfo(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $images = json_decode($product->images) ?: [];
        $product->imgPreview = count($images) > 0 ? $images[0] : null;

        $items = [];
        $headerTemplate = null;

        if ($product->productType === "VARIANT_PRODUCT") {
            $variations = ProductVariation::where("productId", $product->id)->orderBy("id", "asc")->get();
            foreach ($variations as $variation) {
                $names = [];
                $color = Color::find($variation->colorId);
                if ($color) {
                    $names[] = $color->name;
                }
                $shape = Shape::find($variation->shapeId);
                if ($shape) {
                    $names[] = $shape->name;
                }
                $size = Size::find($variation->sizeId);
                if ($size) {
                    $names[] = $size->name;
                }
                $carat = Carat::find($variation->caratId);
                if ($carat) {
                    $names[] = $carat->name;
                }
                $variation->label = implode(", ", $names);

                $saved = PurchaseProduct::where("productId", $product->id)
                    ->where("variantId", $variation->id)
                    ->orderBy("id", "desc")
                    ->first();

                if (!$headerTemplate && $saved) {
                    $headerTemplate = $saved;
                }

                $fallbackOrderItem = null;
                if (!$saved) {
                    $fallbackOrderItem = PurchaseOrderItem::where("productId", $product->id)
                        ->where("variantId", $variation->id)
                        ->orderBy("id", "desc")
                        ->first();
                    if (!$headerTemplate && $fallbackOrderItem && $fallbackOrderItem->purchaseOrder) {
                        $headerTemplate = $fallbackOrderItem->purchaseOrder;
                    }
                }

                $qty = 1;
                $savedUnitCost = $saved
                    ? (float) $saved->unitCost
                    : ($fallbackOrderItem ? (float) $fallbackOrderItem->unitCost : (float) ($variation->costPrice ?? 0));
                $purchaseCost = $savedUnitCost > 0 ? round($savedUnitCost, 2) : 0.0;
                $discountAmount = 0.0;
                $taxRate = $saved ? (float) $saved->taxRate : ($fallbackOrderItem ? (float) $fallbackOrderItem->taxRate : 0.0);
                $subtotal = $purchaseCost;
                $unitCost = $savedUnitCost;

                $productSnapshot = clone $product;
                $productSnapshot->sku = $variation->sku ?: $product->sku;
                $productSnapshot->imgPreview = $variation->image ?: $product->imgPreview;
                $productSnapshot->variation = $variation;

                $items[] = [
                    "id" => 0,
                    "product" => $productSnapshot,
                    "productId" => $product->id,
                    "variantId" => $variation->id,
                    "quantityOrdered" => $qty,
                    "baseUnitCost" => $unitCost,
                    "purchaseCost" => $purchaseCost > 0 ? $purchaseCost : "",
                    "discountAmount" => "",
                    "taxRate" => $taxRate > 0 ? $taxRate : "",
                    "taxAmount" => ($taxRate / 100.0) * $subtotal,
                    "unitCost" => $unitCost,
                    "subtotal" => $subtotal,
                ];
            }
        } else {
            $saved = PurchaseProduct::where("productId", $product->id)
                ->whereNull("variantId")
                ->orderBy("id", "desc")
                ->first();

            $fallbackOrderItem = null;
            if ($saved) {
                $headerTemplate = $saved;
            } else {
                $fallbackOrderItem = PurchaseOrderItem::where("productId", $product->id)
                    ->whereNull("variantId")
                    ->orderBy("id", "desc")
                    ->first();
                if ($fallbackOrderItem && $fallbackOrderItem->purchaseOrder) {
                    $headerTemplate = $fallbackOrderItem->purchaseOrder;
                }
            }

            $qty = 1;
            $savedUnitCost = $saved
                ? (float) $saved->unitCost
                : ($fallbackOrderItem ? (float) $fallbackOrderItem->unitCost : (float) ($product->costPrice ?? 0));
            $purchaseCost = $savedUnitCost > 0 ? round($savedUnitCost, 2) : 0.0;
            $taxRate = $saved ? (float) $saved->taxRate : ($fallbackOrderItem ? (float) $fallbackOrderItem->taxRate : 0.0);
            $subtotal = $purchaseCost;
            $unitCost = $savedUnitCost;

            $productSnapshot = clone $product;
            $productSnapshot->variation = null;

            $items[] = [
                "id" => 0,
                "product" => $productSnapshot,
                "productId" => $product->id,
                "variantId" => null,
                "quantityOrdered" => $qty,
                "baseUnitCost" => $unitCost,
                "purchaseCost" => $purchaseCost > 0 ? $purchaseCost : "",
                "discountAmount" => "",
                "taxRate" => $taxRate > 0 ? $taxRate : "",
                "taxAmount" => ($taxRate / 100.0) * $subtotal,
                "unitCost" => $unitCost,
                "subtotal" => $subtotal,
            ];
        }

        $supplierList = Supplier::where("isActive", true)->get()->each(function ($q) {
            $q->value = $q->id;
            $q->label = $q->name;
        });
        $storeList = Store::where("isActive", true)->get()->each(function ($q) {
            $q->value = $q->id;
            $q->label = $q->name;
        });
        $warehouseList = Warehouse::where("isActive", true)->get()->each(function ($q) {
            $q->value = $q->id;
            $q->label = $q->name;
        });

        $storeId = $headerTemplate->storeId ?? $product->storeId ?? "";
        $warehouseId = $headerTemplate->warehouseId ?? $product->warehouseId ?? "";
        if (!$warehouseId && $storeId) {
            $storeObj = Store::find($storeId);
            $warehouseId = $storeObj ? $storeObj->warehouseId : "";
        }

        return response()->json([
            "status" => "success",
            "data" => [
                "product" => $product,
                "purchaseTemplate" => [
                    "supplierId" => $headerTemplate->supplierId ?? "",
                    "storeId" => $storeId,
                    "warehouseId" => $warehouseId,
                    "shippingCost" => "",
                    "notes" => "",
                    "internalNotes" => "",
                    "items" => $items,
                ],
                "dropdown" => [
                    "supplierList" => $supplierList,
                    "storeList" => $storeList,
                    "warehouseList" => $warehouseList,
                ],
            ],
        ], 200);
    }

    private function _generatePoNumber()
    {
        $year = date('y');
        $prefix = "P{$year}";
        $latest = PurchaseOrder::where('poNumber', 'like', $prefix . '%')->orderBy('poNumber', 'desc')->first();
        $nextNumber = $latest ? ((int) substr($latest->poNumber, -6)) + 1 : 1;
        return $prefix . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);
    }

    private function _handleProductPurchaseOnCreate(Product $product, array $createdVariations, array $purchaseInput)
    {
        $rawItems = $purchaseInput['items'] ?? [];
        $supplierId = !empty($purchaseInput['supplierId']) ? $purchaseInput['supplierId'] : null;
        $storeId = !empty($purchaseInput['storeId']) ? $purchaseInput['storeId'] : null;
        $warehouseId = !empty($purchaseInput['warehouseId']) ? $purchaseInput['warehouseId'] : null;
        if (!$warehouseId && $storeId) {
            $storeObj = Store::find($storeId);
            $warehouseId = $storeObj ? $storeObj->warehouseId : null;
        }
        $shippingCost = (float) ($purchaseInput['shippingCost'] ?? 0);
        $notes = $purchaseInput['notes'] ?? null;
        $internalNotes = $purchaseInput['internalNotes'] ?? null;

        $hasAnyTemplateData = (bool) ($supplierId || $storeId || $shippingCost > 0 || $notes || $internalNotes);
        $preparedItems = [];

        foreach ($rawItems as $idx => $rawItem) {
            $variantId = null;
            $variationModel = null;
            if (count($createdVariations) > 0) {
                $varIdx = isset($rawItem['variationIndex']) && $rawItem['variationIndex'] !== '' ? (int) $rawItem['variationIndex'] : $idx;
                if (isset($createdVariations[$varIdx])) {
                    $variationModel = $createdVariations[$varIdx];
                    $variantId = $variationModel->id;
                }
            }

            $qty = max(0, (int) ($rawItem['quantityOrdered'] ?? 0));
            $purchaseCost = (float) ($rawItem['purchaseCost'] ?? 0);
            $discountAmount = (float) ($rawItem['discountAmount'] ?? 0);
            $taxRate = (float) ($rawItem['taxRate'] ?? 0);
            $subtotal = max(0, $purchaseCost - $discountAmount);
            $unitCost = $qty > 0 ? ($subtotal / $qty) : ($subtotal > 0 ? $subtotal : 0.0);
            $taxAmount = ($taxRate / 100.0) * $subtotal;

            if ($qty > 0 || $purchaseCost > 0 || $discountAmount > 0 || $taxRate > 0) {
                $hasAnyTemplateData = true;
            }

            $preparedItems[] = [
                'variantId' => $variantId,
                'variationModel' => $variationModel,
                'quantityOrdered' => $qty,
                'purchaseCost' => $purchaseCost,
                'discountAmount' => $discountAmount,
                'taxRate' => $taxRate,
                'taxAmount' => $taxAmount,
                'unitCost' => $unitCost,
                'subtotal' => $subtotal,
            ];
        }

        if (!$hasAnyTemplateData) {
            return;
        }

        // 1. Save into purchase_products table (cost & selected purchase data for future purchases)
        foreach ($preparedItems as $pItem) {
            PurchaseProduct::updateOrCreate(
                [
                    'productId' => $product->id,
                    'variantId' => $pItem['variantId'],
                ],
                [
                    'supplierId' => $supplierId,
                    'storeId' => $storeId,
                    'warehouseId' => $warehouseId,
                    'quantityOrdered' => $pItem['quantityOrdered'] > 0 ? $pItem['quantityOrdered'] : 1,
                    'purchaseCost' => $pItem['purchaseCost'],
                    'unitCost' => $pItem['unitCost'],
                    'discountAmount' => $pItem['discountAmount'],
                    'taxRate' => $pItem['taxRate'],
                    'shippingCost' => $shippingCost,
                    'notes' => $notes,
                    'internalNotes' => $internalNotes,
                    'createdBy' => auth()->user()->id,
                    'updatedBy' => auth()->user()->id,
                ]
            );

            if ($pItem['unitCost'] > 0) {
                if ($pItem['variationModel']) {
                    $pItem['variationModel']->update(['costPrice' => $pItem['unitCost']]);
                } else {
                    $product->update(['costPrice' => $pItem['unitCost']]);
                }
            }
        }

        // 2. Create PurchaseOrder + PurchaseOrderItems + receive Stock whenever Qty > 0 is provided
        $orderedItems = array_values(array_filter($preparedItems, fn($it) => $it['quantityOrdered'] > 0));
        if (count($orderedItems) === 0) {
            return;
        }

        if (empty($supplierId) || empty($purchaseInput['orderDate'])) {
            throw new \Exception('Please select Supplier and Order Date when Purchase Qty > 0.');
        }

        $effectiveStoreId = $storeId;
        $effectiveWarehouseId = $warehouseId;
        if (!$effectiveStoreId) {
            $defaultStore = Store::where('isDefault', true)->first() ?? Store::where('isActive', true)->first();
            $effectiveStoreId = $defaultStore ? $defaultStore->id : 1;
            if (!$effectiveWarehouseId && $defaultStore) {
                $effectiveWarehouseId = $defaultStore->warehouseId;
            }
        }
        $effectiveWarehouseId = $effectiveWarehouseId ?: 1;
        $effectiveSupplierId = $supplierId;

        $totalAmount = array_reduce($orderedItems, fn($acc, $it) => $acc + $it['subtotal'], 0.0);
        $totalTax = array_reduce($orderedItems, fn($acc, $it) => $acc + $it['taxAmount'], 0.0);
        $totalDiscount = array_reduce($orderedItems, fn($acc, $it) => $acc + $it['discountAmount'], 0.0);
        $totalQtyOrdered = array_reduce($orderedItems, fn($acc, $it) => $acc + $it['quantityOrdered'], 0);
        $grandTotal = $shippingCost + $totalAmount + $totalTax;

        $tz = config('app.timezone', 'Asia/Phnom_Penh');
        $orderDate = !empty($purchaseInput['orderDate'])
            ? Carbon::parse($purchaseInput['orderDate'])->timezone($tz)->toDateString()
            : now()->timezone($tz)->toDateString();
        $expectedDeliveryDate = !empty($purchaseInput['expectedDeliveryDate'])
            ? Carbon::parse($purchaseInput['expectedDeliveryDate'])->timezone($tz)->toDateString()
            : null;
        $actualDeliveryDate = !empty($purchaseInput['actualDeliveryDate'])
            ? Carbon::parse($purchaseInput['actualDeliveryDate'])->timezone($tz)->toDateString()
            : now()->timezone($tz)->toDateString();

        $poNumber = (!empty($purchaseInput['poNumber']) && $purchaseInput['poNumber'] !== 'auto')
            ? $purchaseInput['poNumber']
            : $this->_generatePoNumber();

        $poData = [
            'storeId' => $effectiveStoreId,
            'supplierId' => $effectiveSupplierId,
            'warehouseId' => $effectiveWarehouseId,
            'poNumber' => $poNumber,
            'orderDate' => $orderDate,
            'expectedDeliveryDate' => $expectedDeliveryDate,
            'actualDeliveryDate' => $actualDeliveryDate,
            'status' => 'received',
            'totalAmount' => $totalAmount,
            'totalTax' => $totalTax,
            'totalDiscount' => $totalDiscount,
            'shippingCost' => $shippingCost,
            'grandTotal' => $grandTotal,
            'totalQtyOrdered' => $totalQtyOrdered,
            'totalQtyReceived' => $totalQtyOrdered,
            'notes' => $notes,
            'internalNotes' => $internalNotes,
            'createdBy' => auth()->user()->id,
            'payAmount' => 0,
        ];

        $purchaseOrder = PurchaseOrder::create($poData);
        ActivityLogger::log('create', 'PurchaseOrder', 'Create Purchase Order: ' . $poNumber, null, $poData);

        foreach ($orderedItems as $oItem) {
            PurchaseOrderItem::create([
                'purchaseOrderId' => $purchaseOrder->id,
                'productId' => $product->id,
                'variantId' => $oItem['variantId'],
                'quantityOrdered' => $oItem['quantityOrdered'],
                'quantityReceived' => $oItem['quantityOrdered'],
                'quantityReturned' => 0,
                'purchaseCost' => $oItem['purchaseCost'],
                'unitCost' => $oItem['unitCost'],
                'subtotal' => $oItem['subtotal'],
                'taxRate' => $oItem['taxRate'],
                'taxAmount' => $oItem['taxAmount'],
                'discountAmount' => $oItem['discountAmount'],
                'notes' => $notes,
            ]);

            $stockQuery = Stock::where('storeId', $effectiveStoreId)
                ->where('warehouseId', $effectiveWarehouseId)
                ->where('productId', $product->id);

            if ($oItem['variantId']) {
                $stockQuery->where('variantId', $oItem['variantId']);
            } else {
                $stockQuery->whereNull('variantId');
            }

            $stock = $stockQuery->first();
            if ($stock) {
                $stock->quantity = (float) $stock->quantity + $oItem['quantityOrdered'];
                $stock->costSnapshot = $oItem['unitCost'];
                $stock->save();
            } else {
                Stock::create([
                    'createById' => auth()->user()->id,
                    'storeId' => $effectiveStoreId,
                    'warehouseId' => $effectiveWarehouseId,
                    'productId' => $product->id,
                    'variantId' => $oItem['variantId'],
                    'quantity' => $oItem['quantityOrdered'],
                    'costSnapshot' => $oItem['unitCost'],
                ]);
            }

            InventoryTransaction::create([
                'productId' => $product->id,
                'variantId' => $oItem['variantId'],
                'warehouseId' => $effectiveWarehouseId,
                'type' => 'receive',
                'quantity' => $oItem['quantityOrdered'],
                'costSnapshot' => $oItem['unitCost'],
                'referenceId' => $purchaseOrder->id,
                'reasonCode' => null,
                'notes' => $notes,
                'createdById' => auth()->user()->id,
            ]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Product::findOrFail($id);
        ActivityLogger::log('delete', 'Product', 'Delete Product: '.$model->name, $model->toArray(), null);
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
                $model = Product::find($id);
                ActivityLogger::log('update', 'Product', 'Update Product: '.$model->name, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'Product', 'Create Product: '.$data['name'], null, $data);
                return Product::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }

    public function generateSku()
    {
        $year = date('y');
        $prefix = "P{$year}";

        $latest = Product::where('sku', 'like', $prefix . '%')->orderBy('sku', 'desc')->first();

        $nextNumber = $latest ? ((int) substr($latest->sku, -5)) + 1 : 1;

        $sku = $prefix . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        return response()->json([
            "message" => "Generate Successfully",
            "status"  => "success",
            "data" => $sku
        ]);
    }
}
