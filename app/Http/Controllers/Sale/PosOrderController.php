<?php

namespace App\Http\Controllers\Sale;

use App\Http\Controllers\Controller;
use App\Models\Carat;
use App\Models\Color;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentHistory;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Store;
use App\Models\Waiter;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PosOrderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $search = request("query", "");
        $status = request("status", "");
        $sortBy = request("sortBy", "recently_added"); // Default sort
        $perPage = request('per_page', 10);

        // 1. Start query with Eager Loading to improve performance
        $query = Order::where(function ($q) use ($search) {
            $q->where("orderNumber", "LIKE", "%$search%");
        });

        // 2. Apply Sorting and Date Filtering from image_560441.png
        switch ($sortBy) {
            case 'ascending':
                $query->orderBy('grandTotal', 'asc');
                break;
            case 'descending':
                $query->orderBy('grandTotal', 'desc');
                break;
            case 'last_7_days':
                $query->where('created_at', '>=', now()->subDays(7))->latest();
                break;
            case 'last_month':
                $query->where('created_at', '>=', now()->subMonth())->latest();
                break;
            case 'recently_added':
            default:
                $query->latest();
                break;
        }

        if ($status != "") {
            $query->where("status", $status);
        }

        // 3. Paginate
        $data = $query->paginate($perPage);

        $data->each(function ($query) {
            $query->date = Carbon::parse($query->created_at)->format("d-m-Y H:i A");
            $query->customer = Customer::find($query->customerId);
            $query->biller = Waiter::find($query->waiterId);
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "title" => request("title", null),
            "slug" => request("slug", null),
            "image" => request("image", null),
            "ordering" => request("ordering", 0),
            "isActive" => request("isActive", true)
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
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
        $model = Order::findOrFail($request->id);
        $model->date = Carbon::parse($model->created_at)->format("d/m/Y H:i A");
        $model->customer = Customer::find($model->customerId);
        $model->biller = Waiter::find($model->waiterId);
        $model->store = Store::find($model->storeId);
        $model->discountAmount = $model->discountType === "PERCENTAGE"
            ? ((float) $model->subtotal * ((float) $model->discount / 100.0))
            : (float) $model->discount;
        $orderItems = OrderItem::where("orderId", $request->id)->orderBy("id", "asc")->get();
        $orderItems->each(function ($item) {
            if ($item->variationId) {
                $variation = ProductVariation::find($item->variationId);
                if ($variation) {
                    $names = [];
                    $color = Color::find($variation->colorId);
                    if ($color) $names[] = $color->name;
                    $shape = Shape::find($variation->shapeId);
                    if ($shape) $names[] = $shape->name;
                    $size = Size::find($variation->sizeId);
                    if ($size) $names[] = $size->name;
                    $carat = Carat::find($variation->caratId);
                    if ($carat) $names[] = $carat->name;
                    $item->variationLabel = implode(", ", $names);
                }
            }
        });
        $model->items = $orderItems;

        return response()->json([
            'message' => 'Get Order detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function orderPaymentHistoryList(Request $request)
    {
        $search = request("query", "");
        $sorting = request("sorting", "desc");

        $data = PaymentHistory::where("orderId", $request->id)->where(function ($query) use ($search) {
            $query->where("paymentNumber", "LIKE", "%$search%");
        })->orderBy('created_at', $sorting)->paginate(request('per_page', 10));

        $data->each(function ($query) {
            $query->paymentDate = Carbon::parse($query->created_at)->format("d/m/Y h:i A");
            $query->processBy = Waiter::where("id", $query->processedBy)->first();
        });

        return response()->json($data);
    }

    public function dropdown()
    {
        $roles = Order::where("isActive", true)->get();
        $roles->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->title;
        });
        return response()->json([
            "status" => "success",
            "data" => $roles
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Order::findOrFail($id);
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
                $model = Order::find($id);
                $model->update($data);
                return $model;
            } else {
                return Order::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
    }
}
