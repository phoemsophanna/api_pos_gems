<?php

namespace App\Exports;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class SoldStockReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = request('query', '');
        $storeId = request('storeId');
        $billerId = request('billerId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');

        $data = Product::query()
            ->when($search, function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->withSum([
                'orderItems as sold_quantity' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'qty')
            ->withSum([
                'orderItems as sold_discount' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'discount')
            ->withSum([
                'orderItems as sold_tax' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'taxAmount')
            ->withSum([
                'orderItems as sold_amount' => function ($query) use ($storeId, $billerId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($orderQuery) use ($storeId, $billerId, $fromDate, $toDate) {
                        $orderQuery->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })
                        ->when($billerId, function ($q) use ($billerId) {
                            $q->where('waiterId', $billerId);
                        })
                        ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'totalCost')
            ->orderByDesc('sold_quantity')
            ->get();

        $data->transform(function ($item) {
            $item->productId = $item->id;
            $item->productCode = $item->sku;
            $item->qty = (float) ($item->sold_quantity ?? 0);
            $item->discount = (float) ($item->sold_discount ?? 0);
            $item->tax = (float) ($item->sold_tax ?? 0);
            $item->grandtotal = (float) ($item->sold_amount ?? 0);

            $productImages = json_decode($item->images, true);
            $item->productImage = is_array($productImages) && isset($productImages[0])
                ? $productImages[0]
                : '';

            $item->makeHidden([
                'id',
                'images',
                'sku',
                'sold_quantity',
                'sold_discount',
                'sold_tax',
                'sold_amount',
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
            'Quantity',
            'Discount',
            'Tax',
            'Total'
        ];
    }

    public function map($item): array
    {
        return [
            $item->productCode,
            $item->name,
            $item->qty,
            $item->discount,
            $item->tax,
            $item->grandtotal,
        ];
    }
}
