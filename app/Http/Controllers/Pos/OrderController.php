<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Carat;
use App\Models\Color;
use App\Models\Customer;
use App\Models\ExtraProduct;
use App\Models\InventoryTransaction;
use App\Models\InvoiceHistory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentHistory;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Stock;
use App\Models\Store;
use App\Models\User;
use App\Models\Waiter;
use App\Models\SaleReturn;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class OrderController extends Controller
{
    public function saveOrder(Request $request)
    {
        DB::beginTransaction();
        try {
            $storeId = request("storeId", "");
            if (!$storeId && request("waiterId")) {
                $waiterModel = Waiter::find(request("waiterId"));
                $waiterUser = $waiterModel ? User::find($waiterModel->userId) : null;
                if ($waiterUser && $waiterUser->storeId) {
                    $storeId = $waiterUser->storeId;
                }
            }
            $hasExplicitStore = !empty($storeId);
            $store = $storeId ? Store::find($storeId) : Store::where("isDefault", true)->first();
            $storeId = $store ? $store->id : 1;
            $warehouseId = $store ? $store->warehouseId : 1;
            $order = Order::find($request->id);
            $item = [
                "id" => request("id", 0),
                "storeId" => $storeId,
                "waiterId" => request("waiterId"),
                "customerId" => $request->customerId,
                "orderNumber" => $request->id ? request("orderNumber") : $this->generateOrderNumberS(),
                "orderRef" => request("orderRef", str_pad(auth()->user()->id, 2, '0', STR_PAD_LEFT) . time()),
                'status' => request("status"),
                "orderTaxAmount" => request("orderTaxAmount", 0.0),
                "taxPercentage" => request("taxPercentage", 0.0),
                "shippingFee" => request("shippingFee", 0.0),
                "discount" => request("discount", 0.0),
                "subtotal" => request("status") == "draft" || !$order ? request("subtotal", 0.0) : $order->subtotal,
                "grandTotal" => request("status") == "draft" || !$order ? request("grandTotal", 0.0) : $order->grandTotal,
                "receive" => request("receive", 0.0),
                "receiveKhr" => request("receiveKhr", 0.0),
                "change" => request("change", 0.0),
                "changeKhr" => request("changeKhr", 0.0),
                "paymentStatus" => request("paymentStatus", "unpaid"),
                "note" => request("note"),
                "remainDue" => request("remainDue", 0.0),
                "remainDueKhr" => request("remainDueKhr", 0.0),
                "paymentNote" => request("paymentNote"),
                "saleNote" => request("saleNote"),
                "staffNote" => request("staffNote"),
                "discountType" => request("discountType"),
                "is_print" => request("is_print"),
            ];

            $biller = Waiter::with("commission_plan")->where("id", request("waiterId"))->first();
            if($biller){
                if ($biller->commission_plan) {
                    $plan = $biller->commission_plan;
                    $item['commission_type'] = $plan->type;
                    $item['commission_value'] = $plan->default_rate;
                    $grandTotal = (request('grandTotal', 0) - request("shippingFee", 0.0));
                    $item['commission_amount'] = $plan->type === 'percentage'
                        ? ($plan->default_rate * $grandTotal) / 100
                        : $plan->default_rate;
                }
            }

            $discount = $item["discountType"] == "CASH" ? $item['discount'] : $item['subtotal'] * ($item['discount'] / 100.0);
            $item['orderTaxAmount'] = request("taxPercentage", 0.0) > 0 ? ($item['subtotal'] - $discount) * (request("taxPercentage", 0.0) / 100.0) : 0.0;

            $exchangeRate = 4000.0;
            $totalReceiveAmount = request('receive', 0.0) + (request('receiveKhr', 0.0) / $exchangeRate);

            if ($order) {
                $item['receive'] = $order->receive + request('receive', 0.0);
                $item['receiveKhr'] = $order->receiveKhr + request('receiveKhr', 0.0);
                $totalReceiveAmount = $item['receive'] + ($item['receiveKhr'] / $exchangeRate);
            }

            if ($totalReceiveAmount > 0.0 && request("remainDue", 0.0) > 0 && request("grandTotal", 0.0) > request("remainDue", 0.0)) {
                $item['paymentStatus'] = "partial_paid";
                $item['status'] = "pending";
            }

            if ($totalReceiveAmount > 0.0 && request("remainDue", 0.0) == request("grandTotal", 0.0)) {
                $item['paymentStatus'] = "unpaid";
            }

            if ($totalReceiveAmount > 0.0 && request("remainDue", 0.0) == 0.0) {
                $item['paymentStatus'] = "paid";
                $item['status'] = "completed";
            }

            if ($order) {
                // $order = Order::where("id", $request->id)->update($item);
                $order->update($item);
                $order->refresh();
            } else {
                $order = Order::create($item);
            }

            $exitedIds = [];
            foreach (request("products", []) as $key => $value) {
                if ($value["id"]) {
                    array_push($exitedIds, $value["id"]);
                }
            }
            OrderItem::where("orderId", $order->id)->whereNotIn("id", $exitedIds)->delete();

            foreach (request("products", []) as $key => $value) {
                OrderItem::updateOrCreate(
                    ["id" => $value["id"] ? $value["id"] : null],
                    [
                        "orderId" => $order->id,
                        "productId" => $value['productId'],
                        "productName" => $value['productName'],
                        "productImage" => $value['productImage'],
                        "productCode" => $value['productCode'],
                        "variationId" => $value['variationId'],
                        "qty" => $value['qty'],
                        "discount" => $value['discount'],
                        "taxAmount" => $value['taxAmount'],
                        "taxPercentage" => $value['taxPercentage'],
                        "unitCost" => $value['unitCost'],
                        "totalCost" => $value['totalCost'],
                        "note" => $value['note']
                    ]
                );

                if (!$value["productId"]) {
                     ExtraProduct::create([
                        "orderId" => $order->id,
                        "billerId" => $order->waiterId,
                        "name" => $value['productName'],
                        "imagePreview" => $value['productImage'],
                        "sku" =>  $value['productCode'],
                        "unitPrice" => $value['unitCost'],
                        "discount" => $value['discount'],
                        "qty" => $value['qty']
                    ]);
                }

                if ($item['status'] == "completed" && $value['productId']) {
                    $stock = Stock::where("warehouseId", request("warehouseId", $warehouseId))
                        ->where("productId", $value['productId'])
                        ->where("variantId", $value['variationId'])
                        ->first();

                    if ((!$stock || $stock->quantity < $value['qty']) && auth()->user() && auth()->user()->isSuperAdmin == 1 && !$hasExplicitStore) {
                        $stock = Stock::where("productId", $value['productId'])
                            ->where("variantId", $value['variationId'])
                            ->where("quantity", ">=", $value['qty'])
                            ->orderBy("quantity", "desc")
                            ->first();
                    }

                    if ($stock) {
                        if ($stock->quantity >= $value['qty']) {
                            $stock->quantity = $stock->quantity - $value['qty'];
                            $stock->save();
                            Log::info("Save stock {$stock->id} success.");
                            InventoryTransaction::create([
                                "productId" => $value['productId'],
                                "variantId" => $value['variationId'],
                                "warehouseId" => $stock->warehouseId ?? request("warehouseId", $warehouseId),
                                "type" => "sale",
                                "quantity" => -$value['qty'],
                                "costSnapshot" => $stock->costSnapshot,
                                "referenceId" => $order->id,
                                "reasonCode" => null,
                                "notes" => $value['note'],
                                "createdById" => auth()->user()->id,
                            ]);
                            Log::info("Save inventory transaction success.");
                        } else {
                            DB::rollBack();
                            return response()->json([
                                "message" => "Store doesn't have product ({$value['sku']}) in stock.",
                                "status"  => "failed"
                            ]);
                        }
                    } else {
                        DB::rollBack();
                        return response()->json([
                            "message" => "Store doesn't have product ({$value['sku']}) in stock.",
                            "status"  => "failed"
                        ]);
                    }
                }
            }

            $this->savePaymentHistory($order->id, request('receive', 0.0), request('receiveKhr', 0.0), request("waiterId"), request("paymentNote"));
            $this->saveInvoiceHistory($order, request("carts", []), request('receive', 0.0), request('receiveKhr', 0.0));

            DB::commit();
            ActivityLogger::log('create', 'Order', 'Create Order: '.$order->orderNumber, null, $order->toArray());
            return response()->json([
                "message" => "Order Successfully",
                "status"  => "success",
                "orderId" => $order->id
            ]);
        } catch (Exception $err) {
            Log::info('Error: ' . $err->getMessage());
            DB::rollBack();
            return response()->json([
                "message" => "Order Failed",
                "status"  => "failed"
            ]);
        }
    }


    public function orderList(Request $request)
    {
        $search = request("query", "");
        $status = request("status", "draft");
        $sorting = request("sorting", "desc");
        $return = request("returns", 0);
        $user_id = auth()->id();
        $waiter = Waiter::where("userId", $user_id)->first();

        $data = Order::where(function ($query) use ($search) {
            $query->where("orderNumber", "LIKE", "%$search%");
        })->when($status == "paid", function ($query) {
            $query->where("paymentStatus", "paid");
        })->when($status == "partial_paid", function ($query) {
            $query->where("paymentStatus", "partial_paid");
        })->when($status == "unpaid", function ($query) {
            $query->where("paymentStatus", "unpaid")
                ->where("status", "!=", "cancelled");
        })->when($return == 1, function($query) {
            $query->where("status", "!=", "returned");
        })->when($user_id != 1, function($query) use ($waiter) {
            if (isset($waiter->id)) {
                $query->where("waiterId", $waiter->id);
            }
        })->orderBy('created_at', $sorting)->paginate(request('per_page', 10));

        $data->each(function ($query) use ($waiter) {
            $query->orderDate = Carbon::parse($query->created_at)->format("d-m-Y h:i A");
            $query->customer = Customer::find($query->customerId);
            $query->waiter = $waiter;
        });

        return response()->json($data);
    }

    public function orderPaymentHistoryList(Request $request)
    {
        $search = request("query", "");
        $sorting = request("sorting", "desc");

        $data = PaymentHistory::where("orderId", $request->id)->where(function ($query) use ($search) {
            $query->where("paymentNumber", "LIKE", "%$search%");
        })->orderBy('created_at', $sorting)->paginate(request('per_page', 10));

        $data->each(function ($query) {
            $query->paymentDate = Carbon::parse($query->created_at)->format("d-m-Y h:i A");
            $query->processBy = Waiter::where("id", $query->processedBy)->first();
        });

        return response()->json($data);
    }

    public function orderInvoiceHistoryList(Request $request)
    {
        $search = request("query", "");
        $sorting = request("sorting", "desc");

        $data = InvoiceHistory::where("orderId", $request->id)->where(function ($query) use ($search) {
            $query->where("invoiceNumber", "LIKE", "%$search%");
        })->orderBy('created_at', $sorting)->paginate(request('per_page', 10));

        // $data->each(function ($query) {
        //     $query->paymentDate = Carbon::parse($query->created_at)->format("d-m-Y h:i A");
        //     $query->processBy = Waiter::where("id", $query->processedBy)->first();
        // });

        return response()->json($data);
    }

    public function invoiceHistoryDetail(Request $request)
    {
        $data = InvoiceHistory::findOrFail($request->id);

        $items = json_decode($data->items);

        // Get Order Items using InvoiceHistory orderId
        $carts = OrderItem::where("orderId", $data->orderId)
            ->orderBy("id", "asc")
            ->get();

        $lang = $request->header("Accept-Language");

        $items = collect($items)->values();

        $carts->each(function ($cart, $index) use ($items, $lang) {

            // Find corresponding history item
            $item = $items->get($index);

            if (!$item) {
                return;
            }

            // Get product ID from OrderItem
            $productId = $cart->productId;

            $product = Product::find($productId);

            if ($product) {

                // Decode product images
                $images = json_decode($product->images, true);

                $item->imagePreview = !empty($images)
                    ? $images[0]
                    : null;

                $item->imageGallery = !empty($images)
                    ? $images
                    : [];

                $item->productId = $product->id;

                $item->product = $product;

                // Get product attribute names
                $getName = function ($value) use ($lang) {
                    if (!$value) {
                        return null;
                    }

                    return $lang == "km" && !empty($value->nameKm)
                        ? $value->nameKm
                        : $value->name;
                };

                $color = Color::find($product->colorId);
                $shape = Shape::find($product->shapeId);
                $size = Size::find($product->sizeId);
                $carat = Carat::find($product->caratId);

                $item->color = $getName($color);
                $item->shape = $getName($shape);
                $item->size = $getName($size);
                $item->carat = $getName($carat);

            } else {

                // Product was deleted
                $item->productId = $productId;

                $item->imagePreview = $item->productImage ?? $cart->productImage ?? null;

                $item->imageGallery = !empty($item->imagePreview)
                    ? [$item->imagePreview]
                    : [];
            }
        });

        $data->items = $items;

        return response()->json([
            'message' => 'Get Product detail success.',
            'status' => 'success',
            'model' => $data
        ], 200);
    }

    public function deleteHolderInvoice(Request $request) {
        try {
            $order = Order::findOrFail($request->id);
            $result = false;
            if ($order) {
                if($order->is_print == 0 && $order->paymentStatus == "unpaid" && $order->status == "draft"){
                    $result = $order->update([
                        "status" => "cancelled"
                    ]);
                }
                if($result) {
                    ActivityLogger::log('update', 'Order', 'Delete Holder Invoice: '.$order->orderNumber, $order->toArray(), null);
                    return response()->json([
                        "status" => "success",
                        "message" => "Delete holder invoice is success."
                    ]);
                } else {
                    return response()->json([
                        "status" => "failed",
                        "message" => "This holder invoice cannot deleted."
                    ]);
                }
            }
        } catch (Exception $err) {
            Log::info('Error: ' . $err->getMessage());
            DB::rollBack();
            return response()->json([
                "message" => "Order Failed",
                "status"  => "failed"
            ]);
        }
    }

    public function returnSaleOrder(Request $request) {
        try {
            $order = Order::findOrFail($request->id);
            $result = false;
            if ($order) {
                if($order->is_print == 1 && $order->paymentStatus == "unpaid" && $order->status == "draft"){
                    $return_result = false;
                    $return = [
                        "customerId" => $order->customerId,
                        "orderId" => $order->id,
                        "returnDate" => \Carbon\Carbon::now()->format("Y-m-d"),
                        "notes" => $request->notes
                    ]; 

                    $return_result = SaleReturn::create($return);
                    
                    if($return_result){
                        $result = $order->update([
                            "status" => "returned"
                        ]);
                    }
                }
                if($result) {
                    ActivityLogger::log('update', 'Order', 'Return Sale Order: '.$order->orderNumber, $order->toArray(), $request->all());
                    return response()->json([
                        "status" => "success",
                        "message" => "Return sales is success."
                    ]);
                } else {
                    return response()->json([
                        "status" => "failed",
                        "message" => "This order cannot returned."
                    ]);
                }
            }
        } catch (Exception $err) {
            Log::info('Error: ' . $err->getMessage());
            DB::rollBack();
            return response()->json([
                "message" => "Return Failed",
                "status"  => "failed"
            ]);
        }
    }

    public function showOrderDetail(Request $request)
    {
        $order = Order::find($request->id);
        $orderStoreId = $order && $order->storeId ? $order->storeId : request("storeId", "");
        $orderStore = $orderStoreId ? Store::find($orderStoreId) : null;
        $orderWarehouseId = $orderStore ? $orderStore->warehouseId : 1;
        $carts = OrderItem::where("orderId", $request->id)->orderBy("id", "asc")->get();
        $lang = $request->header("Accept-Language");

        $carts->each(function ($query) use ($lang, $orderWarehouseId) {
            $query->product = Product::find($query->productId);
            if (!$query->product) {
                $query->product = [
                    "id" => $query->id,
                    "name" => $query->productName,
                    "imagePreview" => $query->productImage,
                    "sku" => $query->productCode,
                    "discount" => $query->discount,
                    "qty" => $query->qty
                ];
            } else {
                $images = json_decode($query->product->images, true);
                $query->product->imagePreview = !empty($images)
                    ? $images[0]
                    : null;
                $query->product->imageGallery = !empty($images)
                    ? $images
                    : [];
                $query->product->qty = Stock::where("warehouseId", request("warehouseId", $orderWarehouseId))
                    ->where("productId", $query->product->id)
                    ->sum("quantity");
                $color = Color::find($query->product->colorId);
                $shape = Shape::find($query->product->shapeId);
                $size = Size::find($query->product->sizeId);
                $carat = Carat::find($query->product->caratId);
                $getName = function ($item) use ($lang) {
                    if (!$item) {
                        return null;
                    }
                    return $lang == "km" && !empty($item->nameKm)
                        ? $item->nameKm
                        : $item->name;
                };
                $query->product->color = $getName($color);
                $query->product->shape = $getName($shape);
                $query->product->size = $getName($size);
                $query->product->carat = $getName($carat);
            }
            $productVariation = ProductVariation::where("productId", $query->productId)->where("id", $query->variationId)->first();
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
                $productVariation->label = implode(", ", $names);
                $productVariation->color = $color ? ($lang == "km" && !empty($color->nameKm) ? $color->nameKm : $color->name) : null;
                $productVariation->shape = $shape ? ($lang == "km" && !empty($shape->nameKm) ? $shape->nameKm : $shape->name) : null;
                $productVariation->size = $size ? ($lang == "km" && !empty($size->nameKm) ? $size->nameKm : $size->name) : null;
                $productVariation->carat = $carat ? ($lang == "km" && !empty($carat->nameKm) ? $carat->nameKm : $carat->name) : null;
                $productVariation->qty = Stock::where("warehouseId", request("warehouseId", $orderWarehouseId))->where("productId", $query->productId)->where("variantId", $productVariation->id)->sum("quantity");
            }
            $query->variation = $productVariation;
            $query->unitPrice = $query->unitCost;
        });

        $order->carts = $carts;
        $order->date = Carbon::parse($order->created_at)->format("d/m/Y H:i A");
        $order->customer = Customer::find($order->customerId);
        $order->biller = Waiter::find($order->waiterId);

        return response()->json([
            'message' => 'Get Product detail success.',
            'status' => 'success',
            'model' => $order
        ], 200);
    }

    public function orderDetail($orderNumber)
    {
        $order = Order::where("orderNumber", $orderNumber)->first();
        $waiter = Waiter::find($order->waiterId);
        $orderItems = OrderItem::where("orderId", $order->id)->orderBy("id", "asc")->get();
        $items = [];
        foreach ($orderItems as $key => $query) {
            $product = Product::find($query->productId);
            $variation = ProductVariation::find($query->variationId);
            $names = [];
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
            }
            array_push($items, [
                "name" =>  $product ? $product->name : "",
                "variation" => count($names) > 0 ? implode(", ", $names) : "",
                "qty" => $query->qty,
                "price" => $query->unitCost,
                "total" =>  $query->totalCost,
            ]);
        }
        return response()->json([
            "message" => "Fetch Order Detail Successfully",
            "status"  => "success",
            "model" => [
                "shopName" => "Camgotech Store",
                "shopAddress" => "Phnom Penh, Cambodia",
                "shopPhone" => "+855 12 345 678",
                "invoiceNumber" => $orderNumber,
                "date" => Carbon::parse($order->created_at)->format("D, d M Y H:i A"),
                "cashier" =>  $waiter ? $waiter->waiterName : "",
                "items" => $items,
                "subtotal" => $order->grandTotal - $order->orderTaxAmount + $order->discount,
                "tax" => $order->orderTaxAmount,
                "total" => $order->grandTotal,
                "paymentMethod" => "Cash",
                "amountPaid" => $order->receive,
                "change" => $order->change,
            ]
        ]);
    }

    private function savePaymentHistory($orderId, $receive, $receiveKhr, $waiterId, $paymentNode) {
        if ($receive > 0.0) {
            PaymentHistory::create([
                "paymentNumber" => $this->generatePaymentNumber("01"),
                "orderId" => $orderId,
                "paymentMethod" => "cash",
                "amount" => $receive,
                "currencyType" => "usd",
                "status" => "success",
                "paymentType" => "sale",
                "processedBy" => $waiterId,
                "notes" => $paymentNode
            ]);
        }

        if ($receiveKhr > 0.0) {
            PaymentHistory::create([
                "paymentNumber" => $this->generatePaymentNumber("02"),
                "orderId" => $orderId,
                "paymentMethod" => "cash",
                "amount" => $receiveKhr,
                "currencyType" => "khr",
                "status" => "success",
                "paymentType" => "sale",
                "processedBy" => $waiterId,
                "notes" => $paymentNode
            ]);
        }
    }

    private function saveInvoiceHistory($order, $orderItems, $receive, $receiveKhr)
    {
        $cashier = Waiter::find($order->waiterId);  
        $customer = Customer::find($order->customerId);
        $items = [];
        foreach ($orderItems as $key => $value) {
            array_push($items, [
                "id" => $key + 1,
                "name" => $value["product"] ? $value["product"]["name"] : "",
                "quantity" => $value["qty"],
                "variation" => $value["variation"] ? $value["variation"]["label"] : "",
                "unitCost" => $value["unitPrice"],
                "amount" => $value["unitPrice"] * $value["qty"],
                "note" => $value["note"],
            ]);
        }

        InvoiceHistory::create([
            "orderId" => $order->id,
            "invoiceNumber" => $this->generateInvoiceNumber($order->id, $order->orderNumber),
            "shopName" => "CamgotechPOS",
            "shopAddress" => "Phnom Penh, Cambodia",
            "shopPhone" => "+855 12 345 678",
            "date" => Carbon::now(),
            "cashier" => $cashier ? $cashier->firstName . " " . $cashier->lastName : auth()->user()->username,
            "billToName" => $customer ? $customer->customerName : "Walk-in",
            "billToAddress" => $customer ? $customer->address : null,
            "billToPhone" => $customer ? $customer->phone : null,
            "items" => json_encode($items),
            "subtotal" => $order->subtotal,
            "shippingFee" => $order->shippingFee,
            "discount" => $order->discount,
            "tax" => $order->orderTaxAmount,
            "taxPer" => $order->taxPercentage,
            "total" => $order->grandTotal,
            "remainDue" => $order->remainDue,
            "paymentMethod" => "CASH",
            "amountPaid" => $order->receive,
            "amountPaidKhr" => $order->receiveKhr,
            "change" => $order->change,
            "changeKhr" => $order->changeKhr,
            "receive" => $receive,
            "receiveKhr" => $receiveKhr,
            "discountType" => $order->discountType,
            "isPrintInvoice" => false,
            "isPrintReceipt" => false,
            "issueById" => auth()->user()->id
        ]);
    }

    public function generateOrderNumber()
    {
        $store = Store::first();
        $storeId = str_pad($store ? $store->id : 0, 2, '0', STR_PAD_LEFT);
        $year = date('y');
        $prefix = "{$storeId}{$year}";

        $latest = Order::where('orderNumber', 'like', $prefix . '%')->orderBy('orderNumber', 'desc')->first();

        $nextNumber = $latest ? ((int) substr($latest->orderNumber, -5)) + 1 : 1;

        $sku = $prefix . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        return response()->json([
            "message" => "Generate Successfully",
            "status"  => "success",
            "model" => $sku
        ]);
    }

    public function generateOrderNumberS()
    {
        $store = Store::first();
        $storeId = str_pad($store ? $store->id : 0, 2, '0', STR_PAD_LEFT);
        $year = date('y');
        $month = date('m');
        $day = date('d');
        $prefix = "$storeId$year$month$day";

        $latest = Order::where('orderNumber', 'like', $prefix . '%')->orderBy('orderNumber', 'desc')->first();

        $nextNumber = $latest ? ((int) substr($latest->orderNumber, -3)) + 1 : 1;

        $sku = $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

        return $sku;
    }

    public function generatePaymentNumber($currency)
    {
        $store = Store::where("isDefault", true)->first();
        $storeId = str_pad(($store ? $store->id : 0), 2, '0', STR_PAD_LEFT);
        $year = date('y');
        $month = date('m');
        $day = date('d');
        $prefix = "PAY-{$currency}{$storeId}-{$year}{$month}{$day}-";

        $latest = PaymentHistory::where('paymentNumber', 'like', $prefix . '%')->orderBy('paymentNumber', 'desc')->first();

        $nextNumber = $latest ? ((int) substr($latest->paymentNumber, -6)) + 1 : 1;

        $sku = $prefix . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);

        return $sku;
    }

    public function generateInvoiceNumber($orderId, $orderNumber)
    {
        $latest = InvoiceHistory::where('orderId', $orderId)->orderBy('id', 'desc')->first();
        $nextNumber = $latest ? ((int) substr($latest->invoiceNumber, strlen("$orderNumber-"))) + 1 : 1;
        return "$orderNumber-$nextNumber";
    }

    // this function use for get data before invoice balance
    public function invoiceHistoryBefore(Request $request) {
        $invoice = InvoiceHistory::select("receiveKhr", "receive", "paymentMethod")->where("orderId", $request->orderId)
                    ->where("id", "<", $request->id)->get();
        return response()->json([
            "status" => "success",
            "invoice" => $invoice
        ]);
    }
}
