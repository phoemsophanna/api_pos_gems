<?php

namespace App\Exports;

use App\Models\Carat;
use App\Models\Color;
use App\Models\OrderItem;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Waiter;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class SaleReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = !empty($this->filters['query']) ? $this->filters['query'] : null;
        $storeId = !empty($this->filters['storeId']) ? $this->filters['storeId'] : null;
        $productId = !empty($this->filters['productId']) ? $this->filters['productId'] : null;
        $variantId = !empty($this->filters['variantId']) ? $this->filters['variantId'] : null;
        $fromDate = !empty($this->filters['fromDate']) ? $this->filters['fromDate'] : null;
        $toDate = !empty($this->filters['toDate']) ? $this->filters['toDate'] : null;
        $status = !empty($this->filters['status']) ? $this->filters['status'] : null;
        $billerId = !empty($this->filters['billerId']) ? $this->filters['billerId'] : null;

        $data = OrderItem::whereHas("order", function ($order) use ($storeId, $fromDate, $toDate, $search, $status, $billerId) {
            $order->when($storeId != null, function ($query) use ($storeId) {
                $query->where("storeId", $storeId);
            })->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                $startDate = Carbon::parse($fromDate)->startOfDay();
                $endDate   = Carbon::parse($toDate)->endOfDay();
                $query->whereBetween('created_at', [$startDate, $endDate]);
            })->where(function ($query) use ($search) {
                $query->where("orderNumber", "LIKE", "%$search%");
            })->when($status, function ($query) use ($status) {
                $query->where("status", $status);
            })->when($billerId != null, function ($query) use ($billerId) {
                $query->where("waiterId", $billerId);
            });
        })->when($productId != null, function ($query) use ($productId) {
            $query->where("productId", $productId);
        })->when($variantId != null, function ($query) use ($variantId) {
            $query->where("variationId", $variantId);
        })->orderBy('created_at', 'desc')->get();

        $count = 0;
        $data->each(function ($query) use ($count) {
            $order = $query->order;
            $query->orderNumber = $order ? $order->orderNumber : null;
            $query->orderDate = $order ?  Carbon::parse($order->created_at)->format("Y-m-d H:i A") : null;
            $productVariation = ProductVariation::where("id", $query->variationId)->first();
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
                $query->variationCode = $productVariation ? $productVariation->sku : "";
                $query->variationLabel = implode(", ", $names);
            }
            $biller = Waiter::find($order->waiterId);
            $query->biller = $biller ? $biller->code . " - " . $biller->firstName . " " . $biller->lastName : "";
            $query->status = $order->status;
            $count = $count + 1;
            $query->count = $count;
            $query->makeHidden(["order"]);
        });

        return $data;
    }

    public function headings(): array
    {
        return ['N0', 'Order Number', 'Biller', 'Product Code', 'Product Name', 'Variation Code', 'Variation', 'Qty', 'Unit Cost', 'Total Cost', 'Status', 'Order Date'];
    }

    public function map($item): array
    {
        return [
            $item->count,
            $item->orderNumber,
            $item->biller,
            $item->productCode,
            $item->productName,
            $item->variationCode,
            $item->variationLabel,
            $item->qty,
            $item->unitCost,
            $item->totalCost,
            $item->status,
            $item->orderDate
        ];
    }
}
