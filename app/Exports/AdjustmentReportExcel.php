<?php

namespace App\Exports;

use Carbon\Carbon;
use App\Models\AdjustmentReason;
use App\Models\InventoryTransaction;
use App\Models\Waiter;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class AdjustmentReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = request('query');
        $warehouseId = request('warehouseId');
        $billerId = request('billerId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');

        $data = InventoryTransaction::query()
            ->where('type', 'adjustment')
            ->when($warehouseId, function ($query) use ($warehouseId) {
                $query->where('warehouseId', $warehouseId);
            })
            ->when($billerId, function ($query) use ($billerId) {
                $query->where('createdById', $billerId);
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('notes', 'like', "%{$search}%")
                        ->orWhere('reasonCode', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                $query->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            })
            ->when($fromDate && !$toDate, function ($query) use ($fromDate) {
                $query->whereDate('created_at', '>=', Carbon::parse($fromDate)->toDateString());
            })
            ->when(!$fromDate && $toDate, function ($query) use ($toDate) {
                $query->whereDate('created_at', '<=', Carbon::parse($toDate)->toDateString());
            })
            ->orderByDesc('created_at')
            ->get();

        $data->transform(function ($item) {
            $product = $item->product;
            $warehouse = $item->warehouse;
            $reason = AdjustmentReason::where('code', $item->reasonCode)->first();
            $biller = Waiter::find($item->createdById);
            if($item->variantId) {
                $variant = $product->variations()->with([
                    "color",
                    "shape",
                    "size",
                    "carat"
                ])->find($item->variantId);
                if ($variant) {
                    $variantNames = [];
                    if ($variant->color) {
                        $variantNames[] = $variant->color->name;
                    }
                    if ($variant->shape) {
                        $variantNames[] = $variant->shape->name;
                    }
                    if ($variant->size) {
                        $variantNames[] = $variant->size->name;
                    }
                    if ($variant->carat) {
                        $variantNames[] = $variant->carat->name;
                    }
                    $item->variantName = implode(' ', $variantNames);
                }
            }
            $item->productName = $product?->name;
            $item->productId = $product?->id;
            $item->productCode = $product?->sku;
            $item->warehouseName = $warehouse?->name;
            $item->adjustmentType = $reason?->name ?? $item->reasonCode;
            $item->quantity = (float) $item->quantity;
            $item->billerName = $biller
                ? $biller->firstName . ' ' . $biller->lastName
                : 'Unknown';
            $item->adjustmentDate = Carbon::parse($item->created_at)->format('Y-m-d');
            $item->adjustmentTime = Carbon::parse($item->created_at)->format('H:i:s');
            $item->adjustmentDateTime = Carbon::parse($item->created_at)->format('Y-m-d H:i A');
            $productImages = json_decode($product->images, true);
            $item->productImage = is_array($productImages) && isset($productImages[0])
                ? $productImages[0]
                : '';

            $item->makeHidden([
                'product',
                'warehouse',
                'reasonCode',
                'createdById',
            ]);

            return $item;
        });

        return $data;
    }

    public function headings(): array
    {
        return [
            'SKU',
            'Product Name',
            'Biller Name',
            'Quantity',
            'Reason',
            'Ajustment Date',
            'Product Variant',
        ];
    }

    public function map($item): array
    {
        return [
            $item->productCode,
            $item->productName,
            $item->billerName,
            $item->quantity,
            $item->adjustmentType,
            $item->adjustmentDate,
            $item->variantName ?? '',
        ];
    }
}
