<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class PurchaseReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = request("query", "");
        $storeId = request("storeId");
        $productId = request("productId");
        $variantId = request("variantId");
        $status = request("status");
        $start_date = request("fromDate");
        $end_date = request("toDate");
        $data = PurchaseOrderItem::whereHas("purchaseOrder", function ($purchase) use ($storeId, $status, $search, $start_date, $end_date) {
            $purchase->when($storeId != null, function ($query) use ($storeId) {
                $query->where("storeId", $storeId);
            })->when($search, function($query) use ($search) {
                $query->where("poNumber", "like", "%".$search."%");
            })->when($status, function($query) use ($status){
                $query->where("status", $status);
            })->when($start_date && $end_date, function ($query) use ($start_date, $end_date) {
                $startDate = Carbon::parse($start_date)->startOfDay();
                $endDate   = Carbon::parse($end_date)->endOfDay();
                $query->whereBetween('orderDate', [$startDate, $endDate]);
            });
        })->when($productId != null, function ($query) use ($productId) {
            $query->where("productId", $productId);
        })->when($variantId != null, function ($query) use ($variantId) {
            $query->where("variantId", $variantId);
        })->orderBy('id', 'desc')->get();

        $data->each(function ($query) {
            $purchase = $query->purchaseOrder;
            $query->purchaseNumber = $purchase ? $purchase->poNumber : null;
            $query->orderDate = $purchase ? $purchase->orderDate : null;
            $query->orderTime = $purchase ? Carbon::parse($purchase->created_at)->format("H:i A") : null;

            $supplier = Supplier::find($purchase->supplierId);
            $query->supplierName = $supplier ? $supplier->name : "Unknown";
            $product = Product::find($query->productId);
            $query->productSku = $product ? $product->sku : null;
            $query->productName = $product ? $product->name : "Unknown";
            $images = $product ? json_decode($product->images) : [];
            $query->productImage = count($images) > 0 ? $images[0] : null;
            $query->status = $purchase ? $purchase->status : null;
            $query->makeHidden(["purchaseOrder"]);
        });
        
        return $data;
    }

    public function headings(): array
    {
        return [
            'Product Name',
            'Purchase No',
            'Quanlity Order',
            'Unit Cost',
            'Subtotal',
            'Order Date',
            'Supplier Name',
            'Status',
        ];
    }

    public function map($item): array
    {
        return [
            $item['productName'] ?? '',
            $item['purchaseNumber'] ?? '',
            $item['quantityOrdered'] ?? '',
            $item['unitCost'] ?? 0,
            $item['subtotal'] ?? '',
            $item['orderDate'] ?? '',
            $item['supplierName'] ?? '',
            $item['status'] ?? '',
        ];
    }
}