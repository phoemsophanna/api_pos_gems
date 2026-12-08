<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\SubCategory;
use App\Models\Shipping;
use App\Models\Stock;
use App\Models\User;
use App\Models\Waiter;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MasterController extends Controller
{
    public function getCategoryList(Request $req)
    {
        $storeId = isset($req->storeId) ? $req->storeId : "";
        $store = $storeId ? Store::where("id", $storeId)->first() : null;
        $isSuperAdminAll = !$store && auth()->user() && auth()->user()->isSuperAdmin == 1;
        $storeId = $store ? $store->id : 1;
        $warehouseId = $store ? $store->warehouseId : 1;
        $lang = $req->header("Accept-Language");

        $categories = Category::where("isActive", true)->orderBy("ordering", "asc")->get();
        $categories->each(function ($query) use ($lang, $storeId, $warehouseId, $isSuperAdminAll) {
            $query->countProduct = Product::where("categoryId", $query->id)->where("isActive", true)->whereExists(function ($query) use ($storeId, $warehouseId, $isSuperAdminAll) {
                $query->selectRaw('1')
                    ->from('stocks')
                    ->whereColumn('stocks.productId', 'products.id')
                    ->when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                        $q->where('stocks.warehouseId', request('warehouseId', $warehouseId));
                    })
                    ->where('stocks.quantity', '>', 0);
            })->count();
            $query->title = $lang == "km" && !empty($query->titleKm) ? $query->titleKm : $query->title;
            $subcategories = SubCategory::where("categoryId", $query->id)->where("isActive", true)->orderBy("ordering", "asc")->get();
            $subcategories->each(function ($query1) use ($storeId, $warehouseId, $isSuperAdminAll) {
                $query1->countProduct = Product::where("subcategoryId", $query1->id)->where("isActive", true)->whereExists(function ($query) use ($storeId, $warehouseId, $isSuperAdminAll) {
                    $query->selectRaw('1')
                        ->from('stocks')
                        ->whereColumn('stocks.productId', 'products.id')
                        ->when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                            $q->where('stocks.warehouseId', request('warehouseId', $warehouseId));
                        })
                        ->where('stocks.quantity', '>', 0);
                })->count();
            });
            $subcategories->each(function($item) use ($lang) {
                $item->title = $lang == "km" && !empty($item->titleKm) ? $item->titleKm : $item->title;
            });
            $query->subcategoryList = $subcategories;
        });



        return response()->json($categories);
    }

    public function getWaiterList()
    {
        $authUser = auth()->user();
        $canFilterByStore = $authUser && ($authUser->isSuperAdmin == 1 || $authUser->canChangeWaiter);
        $waiters = Waiter::where("isActive", 1)
            ->orderBy("ordering", "asc")
            ->orderBy("id", "asc")
            ->get()
            ->filter(function ($query) use ($canFilterByStore) {
                $user = User::find($query->userId);
                if (!$user || !$user->isActive) {
                    return false;
                }
                if ($canFilterByStore) {
                    return !empty($user->storeId) && Store::where("id", $user->storeId)->exists();
                }
                return true;
            })
            ->values();

        $waiters->each(function ($query) {
            $user = User::find($query->userId);
            $store = ($user && $user->storeId) ? Store::find($user->storeId) : null;
            $warehouseId = $store ? $store->warehouseId : null;
            $stockQty = $warehouseId
                ? (int) Stock::where("warehouseId", $warehouseId)->where("quantity", ">", 0)->sum("quantity")
                : 0;

            $query->label = $query->firstName . " " . $query->lastName;
            $query->value = $query->id;
            $query->storeId = $store ? $store->id : null;
            $query->storeName = $store ? $store->name : null;
            $query->warehouseId = $warehouseId;
            $query->stockQty = $stockQty;
            $query->hasStock = $stockQty > 0;
        });
        return response()->json($waiters);
    }

    public function customerSearch(Request $request)
    {
        $search = request('query', "");
        $storeId = request("storeId", "");

        $data = Customer::where(function ($q) use ($search) {
            $q->where('customerName', 'LIKE', "%$search%")
                ->orWhere('phone', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%");
        })->when($storeId, function($query) use ($storeId) {
            $query->where("storeId", $storeId);
        })
            ->limit(10)
            ->get();

        $data->each(function ($query) {
            $query->label = $query->phone . " | " . $query->customerName;
            $query->value = $query->phone . " | " . $query->customerName;
        });

        return response()->json([
            "status" => "success",
            "data" => $data
        ], 200);
    }

    public function showCustomerSelect(Request $request)
    {
        $ids = explode(" | ", request("select", ""));
        $model = Customer::where("phone", $ids[0])->first();

        return response()->json([
            'message' => 'Get PurchaseOrder detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function storeCustomer(Request $request)
    {
        $dataForm = [
            "customerName" => request("customerName", null),
            "phone" => request("phone", null),
            "email" => request("email", null),
            "address" => request("address", null),
            "dob" => Carbon::parse(request("dob"))->toDate(),
            "gender" => request("gender", null),
            "storeId" => $request->storeId
        ];

        $exitedPhone = Customer::where("id", "!=", $request->id)->where("phone", $request->phone)->first();
        if ($exitedPhone) {
            return response()->json([
                'message' => 'Save record is failed. Phone is exited',
                'status' => 'failed'
            ], 200);
        }

        $result = $this->_onSaveCustomer($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        return response()->json([
            'message' => 'Save record is successfully.',
            'data' => $result,
            'status' => 'success'
        ], 200);
    }

    public function getMasterData(Request $req)
    {
        $lang = $req->header("Accept-Language");
        $shipping = Shipping::where("isActive",1)->orderby("id", "asc")->get();
        $shipping->each(function($query) use ($lang){
            $query->label = $lang == "km" && !empty($query->titleKm) ? $query->titleKm : $query->title;
            $query->value = round($query->value, 2);
        });

        return response()->json([
            "status" => "success",
            "taxList" => [
                ["value" => 0, "label" => "0%"],
                ["value" => 5, "label" => "5%"],
                ["value" => 10, "label" => "10%"],
            ],
            // "shippingFee" => [
            //     ["value" => 0, "label" => "Free Shipping"],
            //     ["value" => 1.0, "label" => "$1.00"],
            //     ["value" => 3.0, "label" => "$3.00"],
            // ],
            "shippingFee" => $shipping,
            "discountList" => [
                ["value" => 0, "label" => "0%"],
                ["value" => 5, "label" => "5%"],
                ["value" => 10, "label" => "10%"],
                ["value" => 15, "label" => "15%"],
                ["value" => 20, "label" => "20%"],
                ["value" => 25, "label" => "25%"],
                ["value" => 30, "label" => "30%"],
            ],
            "quickCashUsdList" => [
                ["value" => 1, "label" => "$1"],
                ["value" => 5, "label" => "$5"],
                ["value" => 10, "label" => "$10"],
                ["value" => 20, "label" => "$20"],
                ["value" => 50, "label" => "$50"],
                ["value" => 100, "label" => "$100"],
            ],
            "quickCashKhmList" => [
                ["value" => 1000,   "label" => "១,០០០៛"],
                ["value" => 2000,   "label" => "២,០០០៛"],
                ["value" => 5000,   "label" => "៥,០០០៛"],
                ["value" => 10000,  "label" => "១ ម៉ឺន"],
                ["value" => 20000,  "label" => "២ ម៉ឺន"],
                ["value" => 50000,  "label" => "៥ ម៉ឺន"],
                ["value" => 100000, "label" => "១០ ម៉ឺន"],
                ["value" => 200000, "label" => "២០ ម៉ឺន"],
            ],
            "exchangeRate" => 4000,
            "changeInKhrUnder" => [
                "mod" => 10,
                "change" => 10
            ],
            "taxRate" => 0
        ], 200);
    }

    private function _onSaveCustomer($id, $data)
    {
        try {
            if ($id) {
                $model = Customer::find($id);
                $model->update($data);
                return $model;
            } else {
                return Customer::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }

    public function customerList(Request $request) {
        $search = isset($request["query"]) ? $request["query"] : "";
        $storeId = isset($request->storeId) ? $request->storeId : "";
        
        $data = Customer::where(function($query) use ($search){
            $query->where("customerName", "LIKE", "%".$search."%")
                ->orWhere("phone", "LIKE", "%".$search."%");
        })->when($storeId, function($query) use ($storeId){
            $query->where("storeId", $storeId);
        })->orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function($query){
            $query->dob = Carbon::parse($query->dob)->format("d M Y");
        });
        return response()->json($data, 200);
    }
}
