<?php

namespace App\Exports;

use App\Models\Product;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class InventoryReportExcel implements FromCollection, WithHeadings, WithMapping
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
        $fromDate = request('fromDate');
        $toDate = request('toDate');
        $categoryId = request('categoryId');
        $warehouseId = request('warehouseId');
        $isStoreFiltered = !empty($storeId) || !empty($warehouseId);

        $stockQtyScope = function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
            $q->when($storeId, function ($q) use ($storeId) {
                $q->where('storeId', $storeId);
            });

            $q->when($warehouseId, function ($q) use ($warehouseId) {
                $q->where('warehouseId', $warehouseId);
            });

            $q->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                $q->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            });
        };

        $latestStockBindings = [];
        $latestStockWhere = 'stocks.productId = products.id';
        if ($storeId) {
            $latestStockWhere .= ' AND stocks.storeId = ?';
            $latestStockBindings[] = (int) $storeId;
        }
        if ($warehouseId) {
            $latestStockWhere .= ' AND stocks.warehouseId = ?';
            $latestStockBindings[] = (int) $warehouseId;
        }

        $data = Product::select('products.*')
            ->selectRaw(
                "GREATEST(COALESCE((SELECT MAX(stocks.updated_at) FROM stocks WHERE {$latestStockWhere}), '1970-01-01 00:00:00'), COALESCE(products.updated_at, products.created_at, '1970-01-01 00:00:00')) as latest_updated_at",
                $latestStockBindings
            )
            ->with([
                'category',
                'color',
                'shape',
                'size',
                'carat',

                'variations' => function ($query) use ($stockQtyScope) {
                    $query->with([
                        'color',
                        'shape',
                        'size',
                        'carat',
                    ]);

                    $query->withSum([
                        'stocks as available_quantity' => $stockQtyScope,
                    ], 'quantity');
                },
            ])
            ->when($categoryId, function ($q) use ($categoryId) {
                $q->where('categoryId', $categoryId);
            })
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->where(function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                $bindings = [];
                $cond = 's.productId = products.id';
                if ($storeId) {
                    $cond .= ' AND s.storeId = ?';
                    $bindings[] = (int) $storeId;
                }
                if ($warehouseId) {
                    $cond .= ' AND s.warehouseId = ?';
                    $bindings[] = (int) $warehouseId;
                }
                if ($fromDate && $toDate) {
                    $cond .= ' AND s.created_at BETWEEN ? AND ?';
                    $bindings[] = Carbon::parse($fromDate)->startOfDay()->toDateTimeString();
                    $bindings[] = Carbon::parse($toDate)->endOfDay()->toDateTimeString();
                }
                $q->whereRaw("(SELECT COALESCE(SUM(s.quantity), 0) FROM stocks s WHERE {$cond}) > 0", $bindings);
            })
            ->withSum([
                'stocks as available_quantity' => $stockQtyScope,
            ], 'quantity')
            ->orderByDesc('latest_updated_at')
            ->orderByDesc('products.id')
            ->get();

        $items = collect();

        foreach ($data as $product) {

            /*
            |--------------------------------------------------------------------------
            | Product with variations
            |--------------------------------------------------------------------------
            */

            if ($product->variations && $product->variations->count() > 0) {

                foreach ($product->variations as $variation) {
                    $variationQty = (float) ($variation->available_quantity ?? 0);
                    if ($variationQty <= 0) {
                        continue;
                    }

                    $items->push([
                        'sku' => $product->sku,

                        'productName' => $product->name,

                        'categoryName' => $product->category?->title ?? $product->category?->name,

                        'available_quantity' =>
                            $variation->available_quantity ?? 0,

                        'colorName' =>
                            $variation->color?->name
                            ?? $product->color?->name,

                        'shapeName' =>
                            $variation->shape?->name
                            ?? $product->shape?->name,

                        'sizeName' =>
                            $variation->size?->name
                            ?? $product->size?->name,

                        'caratName' =>
                            $variation->carat?->name
                            ?? $product->carat?->name,
                    ]);
                }

            } else {

                /*
                |--------------------------------------------------------------------------
                | Product without variation
                |--------------------------------------------------------------------------
                */

                $items->push([
                    'sku' => $product->sku,

                    'productName' => $product->name,

                    'categoryName' => $product->category?->title ?? $product->category?->name,

                    'available_quantity' =>
                        $product->available_quantity ?? 0,

                    'colorName' =>
                        $product->color?->name,

                    'shapeName' =>
                        $product->shape?->name,

                    'sizeName' =>
                        $product->size?->name,

                    'caratName' =>
                        $product->carat?->name,
                ]);
            }
        }

        return $items;
    }

    public function headings(): array
    {
        return [
            'SKU',
            'Product Name',
            'Category',
            'Available Quantity',
            'Color',
            'Shape',
            'Size',
            'Carat',
        ];
    }

    public function map($item): array
    {
        return [
            $item['sku'] ?? '',
            $item['productName'] ?? '',
            $item['categoryName'] ?? '',
            $item['available_quantity'] ?? 0,
            $item['colorName'] ?? '',
            $item['shapeName'] ?? '',
            $item['sizeName'] ?? '',
            $item['caratName'] ?? '',
        ];
    }
}