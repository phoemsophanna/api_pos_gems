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

class BestSellerReportExcel implements FromCollection, WithHeadings, WithMapping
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
        $fromDate = !empty($this->filters['fromDate']) ? $this->filters['fromDate'] : null;
        $toDate = !empty($this->filters['toDate']) ? $this->filters['toDate'] : null;

        $data = Product::with([
                'category',
                'variations',
            ])
            ->withSum([
                'orderItems as sold_quantity' => function ($query) use ($storeId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($order) use ($storeId, $fromDate, $toDate) {
                        $order->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        });
                        $order->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'qty')
            ->withSum([
                'orderItems as sold_amount' => function ($query) use ($storeId, $fromDate, $toDate) {
                    $query->whereHas('order', function ($order) use ($storeId, $fromDate, $toDate) {
                        $order->when($storeId, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        });
                        $order->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay(),
                            ]);
                        });
                    });
                }
            ], 'totalCost')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('sold_quantity')
            ->get();

        return $data;
    }

    public function headings(): array
    {
        return ['SKU', 'Product Name', 'Category', 'Sold Qty', 'Sold Amount'];
    }

    public function map($item): array
    {
        return [
            $item->sku,
            $item->name,
            $item->category ? $item->category->title : "",
            $item->sold_quantity,
            $item->sold_amount
        ];
    }
}
