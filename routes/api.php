<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileStorageController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SystemControllers as SystemControllers;
use App\Http\Controllers\Inventory as Inventory;
use App\Http\Controllers\Stock as Stock;
use App\Http\Controllers\People as People;
use App\Http\Controllers\Purchase as Purchase;
use App\Http\Controllers\Pos as Pos;
use App\Http\Controllers\Sale as Sale;
use App\Http\Controllers\Report as Report;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('/login', [AuthController::class, 'login']);
Route::post('/pos/login', [Pos\AuthController::class, 'login']);

// Protected routes
Route::middleware('auth:api')->group(function () {
    Route::group(["prefix" => "user"], function () {
        Route::get("/", [AuthController::class, "accountInfo"]);
        Route::post("/logout", [AuthController::class, "logout"]);
    });

    Route::group(['prefix' => 'users'], function () {
        Route::get("/", [UserController::class, "index"]);
        Route::post("/", [UserController::class, "store"]);
        Route::get("/detail", [UserController::class, "show"]);
        Route::delete("/delete/{id}", [UserController::class, "destroy"]);
    });

    // Phanna
    Route::group(['prefix' => 'shipping-fee'], function () {
        Route::get("/", [People\ShippingController::class, "index"]);
        Route::post("/", [People\ShippingController::class, "store"]);
        Route::get("/detail", [People\ShippingController::class, "show"]);
        Route::get("/dropdown", [People\ShippingController::class, "dropdown"]);
        Route::delete("/delete/{id}", [People\ShippingController::class, "destroy"]);
    });

    Route::group(['prefix' => 'activity-logs'], function () {
        Route::get("/", [SystemControllers\ActivityLogController::class, "index"]);
        Route::get("/detail", [SystemControllers\ActivityLogController::class, "show"]);
    });
    // End Phanna

    Route::group([
        'prefix' => 'roles',
        // 'middleware' => 'canPermission:Roles & Permissions,auto,admin',
    ], function () {
        Route::get("/", [SystemControllers\RoleController::class, "index"]);
        Route::post("/", [SystemControllers\RoleController::class, "store"]);
        Route::get("/detail", [SystemControllers\RoleController::class, "show"]);
        Route::get("/dropdown", [SystemControllers\RoleController::class, "dropdown"]);
        Route::post("/savePermission", [SystemControllers\RoleController::class, "savePermission"]);
        Route::get("/role-dropdown", [SystemControllers\RoleController::class, "roleDropdown"]);
        Route::delete("/delete/{id}", [SystemControllers\RoleController::class, "destroy"]);
    });

    Route::group([
        'prefix' => 'permissions'
    ], function(){
        Route::get("/", [SystemControllers\PermissionController::class, "getUserPermission"]);
    });

    // Inventory
    Route::group(['prefix' => 'categories'], function () {
        Route::get("/", [Inventory\CategoryController::class, "index"]);
        Route::post("/", [Inventory\CategoryController::class, "store"]);
        Route::get("/detail", [Inventory\CategoryController::class, "show"]);
        Route::get("/dropdown", [Inventory\CategoryController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\CategoryController::class, "destroy"]);
    });
    Route::group(['prefix' => 'extra-products'], function () {
        Route::get("/", [Inventory\ExtraProductController::class, "index"]);
        Route::post("/", [Inventory\ExtraProductController::class, "store"]);
        Route::get("/detail", [Inventory\ExtraProductController::class, "show"]);
        Route::get("/dropdown", [Inventory\ExtraProductController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\ExtraProductController::class, "destroy"]);
    });
    Route::group(['prefix' => 'sub-categories'], function () {
        Route::get("/", [Inventory\SubCategoryController::class, "index"]);
        Route::post("/", [Inventory\SubCategoryController::class, "store"]);
        Route::get("/detail", [Inventory\SubCategoryController::class, "show"]);
        Route::delete("/delete/{id}", [Inventory\SubCategoryController::class, "destroy"]);
    });
    Route::group(['prefix' => 'brands'], function () {
        Route::get("/", [Inventory\BrandController::class, "index"]);
        Route::post("/", [Inventory\BrandController::class, "store"]);
        Route::get("/detail", [Inventory\BrandController::class, "show"]);
        Route::get("/dropdown", [Inventory\BrandController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\BrandController::class, "destroy"]);
    });
    Route::group(['prefix' => 'units'], function () {
        Route::get("/", [Inventory\UnitController::class, "index"]);
        Route::post("/", [Inventory\UnitController::class, "store"]);
        Route::get("/detail", [Inventory\UnitController::class, "show"]);
        Route::get("/dropdown", [Inventory\UnitController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\UnitController::class, "destroy"]);
    });
    Route::group(['prefix' => 'stores'], function () {
        Route::get("/", [Inventory\StoreController::class, "index"]);
        Route::post("/", [Inventory\StoreController::class, "store"]);
        Route::get("/detail", [Inventory\StoreController::class, "show"]);
        Route::get("/dropdown", [Inventory\StoreController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\StoreController::class, "destroy"]);
        Route::get("/warehouse-list", [Inventory\StoreController::class, "warehouse"]);
    });
    Route::group(['prefix' => 'warehouses'], function () {
        Route::get("/", [Inventory\WarehouseController::class, "index"]);
        Route::post("/", [Inventory\WarehouseController::class, "store"]);
        Route::get("/detail", [Inventory\WarehouseController::class, "show"]);
        Route::get("/dropdown", [Inventory\WarehouseController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\WarehouseController::class, "destroy"]);
    });
    Route::group(['prefix' => 'products'], function () {
        Route::get("/", [Inventory\ProductController::class, "index"]);
        Route::post("/", [Inventory\ProductController::class, "store"]);
        Route::post("/gen-sku", [Inventory\ProductController::class, "generateSku"]);
        Route::get("/detail", [Inventory\ProductController::class, "show"]);
        Route::get("/purchase-info", [Inventory\ProductController::class, "purchaseInfo"]);
        Route::get("/dropdown", [Inventory\ProductController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\ProductController::class, "destroy"]);
    });
    Route::group(['prefix' => 'warranties'], function () {
        Route::get("/", [Inventory\WarrantyController::class, "index"]);
        Route::post("/", [Inventory\WarrantyController::class, "store"]);
        Route::get("/detail", [Inventory\WarrantyController::class, "show"]);
        Route::get("/dropdown", [Inventory\WarrantyController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\WarrantyController::class, "destroy"]);
    });
    Route::group(['prefix' => 'colors'], function () {
        Route::get("/", [Inventory\ColorController::class, "index"]);
        Route::post("/", [Inventory\ColorController::class, "store"]);
        Route::get("/detail", [Inventory\ColorController::class, "show"]);
        Route::get("/dropdown", [Inventory\ColorController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\ColorController::class, "destroy"]);
    });
    Route::group(['prefix' => 'commission-plans'], function () {
        Route::get("/", [People\CommissionPlanController::class, "index"]);
        Route::post("/", [People\CommissionPlanController::class, "store"]);
        Route::get("/detail", [People\CommissionPlanController::class, "show"]);
        Route::get("/dropdown", [People\CommissionPlanController::class, "dropdown"]);
        Route::delete("/delete/{id}", [People\CommissionPlanController::class, "destroy"]);
    });
    Route::group(['prefix' => 'shapes'], function () {
        Route::get("/", [Inventory\ShapeController::class, "index"]);
        Route::post("/", [Inventory\ShapeController::class, "store"]);
        Route::get("/detail", [Inventory\ShapeController::class, "show"]);
        Route::get("/dropdown", [Inventory\ShapeController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\ShapeController::class, "destroy"]);
    });
    Route::group(['prefix' => 'sizes'], function () {
        Route::get("/", [Inventory\SizeController::class, "index"]);
        Route::post("/", [Inventory\SizeController::class, "store"]);
        Route::get("/detail", [Inventory\SizeController::class, "show"]);
        Route::get("/dropdown", [Inventory\SizeController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\SizeController::class, "destroy"]);
    });
    Route::group(['prefix' => 'sizes'], function () {
        Route::get("/", [Inventory\SizeController::class, "index"]);
        Route::post("/", [Inventory\SizeController::class, "store"]);
        Route::get("/detail", [Inventory\SizeController::class, "show"]);
        Route::get("/dropdown", [Inventory\SizeController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\SizeController::class, "destroy"]);
    });
    Route::group(['prefix' => 'carats'], function () {
        Route::get("/", [Inventory\CaratController::class, "index"]);
        Route::post("/", [Inventory\CaratController::class, "store"]);
        Route::get("/detail", [Inventory\CaratController::class, "show"]);
        Route::get("/dropdown", [Inventory\CaratController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Inventory\CaratController::class, "destroy"]);
    });
    Route::group(['prefix' => 'stock-adjustment'], function () {
        Route::get("/", [Stock\StockAdjustmentController::class, "index"]);
        Route::post("/", [Stock\StockAdjustmentController::class, "store"]);
        Route::get("/detail", [Stock\StockAdjustmentController::class, "show"]);
        Route::get("/dropdown", [Stock\StockAdjustmentController::class, "dropdown"]);
        // Route::delete("/delete/{id}", [Inventory\CaratController::class, "destroy"]);
    });
    Route::group(['prefix' => 'suppliers'], function () {
        Route::get("/", [People\SupplierController::class, "index"]);
        Route::post("/", [People\SupplierController::class, "store"]);
        Route::get("/detail", [People\SupplierController::class, "show"]);
        Route::get("/dropdown", [People\SupplierController::class, "dropdown"]);
        Route::delete("/delete/{id}", [People\SupplierController::class, "destroy"]);
    });
    Route::group(['prefix' => 'waiters'], function () {
        Route::get("/", [People\WaiterController::class, "index"]);
        Route::post("/", [People\WaiterController::class, "store"]);
        Route::get("/detail", [People\WaiterController::class, "show"]);
        Route::get("/dropdown", [People\WaiterController::class, "dropdown"]);
        Route::delete("/delete/{id}", [People\WaiterController::class, "destroy"]);
    });
    Route::group(['prefix' => 'customers'], function () {
        Route::get("/", [People\CustomerController::class, "index"]);
        Route::post("/", [People\CustomerController::class, "store"]);
        Route::get("/detail", [People\CustomerController::class, "show"]);
        Route::get("/dropdown", [People\CustomerController::class, "dropdown"]);
        Route::delete("/delete/{id}", [People\CustomerController::class, "destroy"]);
    });
    Route::group(['prefix' => 'purchase-order'], function () {
        Route::get("/", [Purchase\PurchaseOrderController::class, "index"]);
        Route::get("/product-search", [Purchase\PurchaseOrderController::class, "productSearch"]);
        Route::get("/product-detail", [Purchase\PurchaseOrderController::class, "showProductSelect"]);
        Route::post("/", [Purchase\PurchaseOrderController::class, "store"]);
        Route::post("/update-status", [Purchase\PurchaseOrderController::class, "updateStatus"]);
        Route::get("/detail", [Purchase\PurchaseOrderController::class, "show"]);
        Route::get("/dropdown", [Purchase\PurchaseOrderController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Purchase\PurchaseOrderController::class, "destroy"]);
    });
    Route::group(['prefix' => 'purchase-return'], function () {
        Route::get("/", [Purchase\PurchaseReturnController::class, "index"]);
        Route::get("/product-search", [Purchase\PurchaseReturnController::class, "productSearch"]);
        Route::get("/product-detail", [Purchase\PurchaseReturnController::class, "showProductSelect"]);
        Route::post("/", [Purchase\PurchaseReturnController::class, "store"]);
        Route::post("/update-status", [Purchase\PurchaseReturnController::class, "updateStatus"]);
        Route::get("/detail", [Purchase\PurchaseReturnController::class, "show"]);
        Route::get("/dropdown", [Purchase\PurchaseReturnController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Purchase\PurchaseReturnController::class, "destroy"]);
    });
    Route::group(['prefix' => 'stock-transfer'], function () {
        Route::get("/", [Stock\StockTransferController::class, "index"]);
        Route::post("/", [Stock\StockTransferController::class, "store"]);
        Route::get("/detail", [Stock\StockTransferController::class, "show"]);
        Route::get("/dropdown", [Stock\StockTransferController::class, "dropdown"]);
        Route::get("/product-search", [Stock\StockTransferController::class, "productSearch"]);
        Route::get("/product-detail", [Stock\StockTransferController::class, "showProductSelect"]);
        Route::delete("/delete/{id}", [Stock\StockTransferController::class, "destroy"]);
    });

    Route::group(['prefix' => 'pos-orders'], function () {
        Route::get("/", [Sale\PosOrderController::class, "index"]);
        Route::post("/", [Sale\PosOrderController::class, "store"]);
        Route::get("/detail", [Sale\PosOrderController::class, "show"]);
        Route::get("/dropdown", [Sale\PosOrderController::class, "dropdown"]);
        Route::delete("/delete/{id}", [Sale\PosOrderController::class, "destroy"]);
        Route::get("/payment-history-list", [Sale\PosOrderController::class, "orderPaymentHistoryList"]);
    });

    Route::group(['prefix' => 'return-sales'], function(){
        Route::get("/", [Sale\SaleReturnController::class, "index"]);
        Route::get("/details", [Sale\SaleReturnController::class, "show"]);
        Route::post("/update-status", [Sale\SaleReturnController::class, "updateStatus"]);
    });

    Route::get('/admin-dashboard', [Report\AdminDashboardController::class, 'index']);

    Route::group(['prefix' => 'sale-report'], function() {
        Route::get("/", [Report\SaleReportController::class, "index"]);
        Route::get("/dashboard", [Report\SaleReportController::class, "saleReportDashboard"]);
        Route::get("/dropdown", [Report\SaleReportController::class, "dropdown"]);
        Route::get("/product-search", [Report\SaleReportController::class, "productSearch"]);
        Route::get("/export-excel", [Report\SaleReportController::class, "exportSaleReport"]);
    });
    Route::group(['prefix' => 'order-sale-report'], function() {
        Route::get("/", [Report\OrderSaleReportController::class, "index"]);
        Route::get("/dashboard", [Report\OrderSaleReportController::class, "dashboard"]);
        Route::get("/dropdown", [Report\OrderSaleReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\OrderSaleReportController::class, "exportExcel"]);
    });
    Route::group(['prefix' => 'purchase-report'], function() {
        Route::get("/", [Report\PurchaseReportController::class, "index"]);
        Route::get("/dashboard", [Report\PurchaseReportController::class, "dashboard"]);
        Route::get("/export-excel", [Report\PurchaseReportController::class, "exportReport"]);
    });
    Route::group(['prefix' => 'income-expense-report'], function() {
        Route::get("/", [Report\IncomeExpenseReportController::class, "index"]);
        Route::get("/dropdown", [Report\IncomeExpenseReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\IncomeExpenseReportController::class, "exportExcel"]);
    });

    // Phanna
    Route::group(['prefix' => 'inventory-report'], function() {
        Route::get("/", [Report\InventoryReportController::class, "index"]);
        Route::get("/dropdown", [Report\InventoryReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\InventoryReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'supplier-report'], function() {
        Route::get("/", [Report\SupplierReportController::class, "index"]);
        Route::get("/export-excel", [Report\SupplierReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'customer-report'], function() {
        Route::get("/", [Report\CustomerReportController::class, "index"]);
        Route::get("/export-excel", [Report\CustomerReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'stock-history-report'], function() {
        Route::get("/", [Report\StockHistoryReportController::class, "index"]);
        Route::get("/dropdown", [Report\StockHistoryReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\StockHistoryReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'sold-stock-report'], function() {
        Route::get("/", [Report\SoldStockReportController::class, "index"]);
        Route::get("/dropdown", [Report\SoldStockReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\SoldStockReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'adjustment-report'], function() {
        Route::get("/", [Report\AdjustmentReportController::class, "index"]);
        Route::get("/dropdown", [Report\AdjustmentReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\AdjustmentReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'stock-report'], function() {
        Route::get("/", [Report\StockReportController::class, "index"]);
        Route::get("/dropdown", [Report\StockReportController::class, "dropdown"]);
        Route::get("/export-excel", [Report\StockReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'best-seller-report'], function() {
        Route::get("/", [Report\BestSellerReportController::class, "index"]);
        Route::get("/dropdown", [Report\BestSellerReportController::class, "dropdown"]);
        Route::get("/product-search", [Report\BestSellerReportController::class, "productSearch"]);
        Route::get("/export-excel", [Report\BestSellerReportController::class, "exportSaleReport"]);
    });

    Route::group(['prefix' => 'commission-report'], function() {
        Route::get("/", [Report\CommissionReportController::class, "index"]);
        Route::get("/export-excel", [Report\CommissionReportController::class, "exportReport"]);
    });

    Route::group(['prefix' => 'pos'], function () {

        Route::group(["prefix" => "user"], function () {
            Route::get("/", [Pos\AuthController::class, "accountInfo"]);
            Route::post("/logout", [Pos\AuthController::class, "logout"]);
        });

        Route::get("/master", [Pos\MasterController::class, "getMasterData"]);
            // ->middleware('canPermission:Pos,view,pos');
        Route::get("/category-list", [Pos\MasterController::class, "getCategoryList"]);
            // ->middleware('canPermission:Pos,view,pos');
        Route::get("/waiter-list", [Pos\MasterController::class, "getWaiterList"]);
            // ->middleware('canPermission:Pos,view,pos');
        Route::get("/customer-list", [Pos\MasterController::class, "customerList"]);
            // ->middleware('canPermission:Customer,view,pos');
        Route::get("/customer-search", [Pos\MasterController::class, "customerSearch"]);
            // ->middleware('canPermission:Customer,view,pos');
        Route::get("/customer-detail", [Pos\MasterController::class, "showCustomerSelect"]);
            // ->middleware('canPermission:Customer,view,pos');
        Route::post("/customer-save", [Pos\MasterController::class, "storeCustomer"]);
            // ->middleware('canPermission:Customer,create,pos');
        Route::group(['prefix' => 'products'], function () {
            Route::get("/", [Pos\ProductController::class, "index"]);
            Route::get("/detail", [Pos\ProductController::class, "show"]);
        });
        Route::group(["prefix" => "orders"], function () {
            Route::get("/", [Pos\OrderController::class, "orderList"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::get("/payment-history-list", [Pos\OrderController::class, "orderPaymentHistoryList"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::get("/invoice-history-list", [Pos\OrderController::class, "orderInvoiceHistoryList"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::get("/invoice-detail", [Pos\OrderController::class, "invoiceHistoryDetail"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::get("/show", [Pos\OrderController::class, "showOrderDetail"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::get("/gen-number", [Pos\OrderController::class, "generateOrderNumber"]);
                // ->middleware('canPermission:Pos,view,pos');
            Route::get("/detail/{orderNumber}", [Pos\OrderController::class, "orderDetail"]);
                // ->middleware('canPermission:Report,view,pos');
            Route::post("/save", [Pos\OrderController::class, "saveOrder"]);
                // ->middleware('canPermission:Pos,view,pos');
            // Phanna
            Route::delete("/delete-holder", [Pos\OrderController::class, "deleteHolderInvoice"]);
                // ->middleware('canPermission:Transactions,delete,pos');
            Route::post("/return-sales", [Pos\OrderController::class, "returnSaleOrder"]);
                // ->middleware('canPermission:Transactions,sale_returns,pos');
            // this for data paid before for Balance 
            Route::get("/invoice-before", [Pos\OrderController::class, "invoiceHistoryBefore"]);
                // ->middleware('canPermission:Report,view,pos');
        });
        Route::group(["prefix" => "reports"], function(){
            Route::get("/orderList", [Pos\ReportController::class, "index"]);
            Route::get("/filterStatus", [Pos\ReportController::class, "filterStatus"]);
        });
        Route::get("/dashboard", [Pos\DashboardController::class, "index"])
            ->middleware('canPermission:Dashboard,view,pos');
        Route::group(["prefix" => "user-managements"], function(){
            Route::get("/", [Pos\UserController::class, "accountInfo"]);
            Route::post("/", [Pos\UserController::class, "saveUser"]);
        });
        Route::group(["prefix" => "permissions"], function(){
            Route::get("/", [Pos\PermissionController::class, "getUserPermission"]);
        });
    });
});

Route::post("/save-image/{dir}", [FileStorageController::class, "uploadImage"]);
Route::delete("/save-image/{dir}", [FileStorageController::class, "deleteImage"]);
Route::get("/save-image/{dir}", [FileStorageController::class, "previewImage"]);
Route::get("/preview-image", [FileStorageController::class, "previewImage1"]);
