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

class StockHistoryReportExcel implements FromCollection, WithHeadings, WithMapping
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
        $storeId = null;
        $fromDate = request('fromDate');
        $toDate = request('toDate');
        $categoryId = request('categoryId');
        $warehouseId = request('warehouseId');

        $data = Product::with([
            'category',
            'variations' => function ($query) use ($storeId, $warehouseId, $fromDate, $toDate) {
                $query->with([
                    'color',
                    'shape',
                    'size',
                    'carat',
                ])
                // Initial
                ->withSum([
                    'inventory_transactions as initial_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate) {
                        $q->when($warehouseId, fn($q) => $q->where('warehouseId', $warehouseId));
                        if ($fromDate) {
                            $q->where(
                                'created_at',
                                '<',
                                Carbon::parse($fromDate)->startOfDay()
                            );
                        }
                    }
                ], 'quantity')
                // Added
                ->withSum([
                    'inventory_transactions as added_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                        $q->when($warehouseId, fn($q) => $q->where('warehouseId', $warehouseId));
                        if ($fromDate && $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay()
                            ]);
                        }
                        $q->where(function ($q) {
                            $q->whereIn('type', [
                                'receive',
                                'transfer_in',
                                'return'
                            ])
                            ->orWhere(function ($q) {
                                $q->where('type', 'adjustment')
                                ->where('quantity', '>', 0);
                            });
                        });
                    }
                ], 'quantity')
                // Sold
                ->withSum([
                    'inventory_transactions as sold_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                        $q->when($warehouseId, fn($q) => $q->where('warehouseId', $warehouseId));
                        if ($fromDate && $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay()
                            ]);
                        }
                        $q->where('type', 'sale');
                    }
                ], 'quantity')
                // Defective
                ->withSum([
                    'inventory_transactions as defective_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                        $q->when($warehouseId, fn($q) => $q->where('warehouseId', $warehouseId));
                        if ($fromDate && $toDate) {
                            $q->whereBetween('created_at', [
                                Carbon::parse($fromDate)->startOfDay(),
                                Carbon::parse($toDate)->endOfDay()
                            ]);
                        }
                        $q->where(function ($q) {
                            $q->whereIn('type', [
                                'damage',
                                'waste'
                            ])
                            ->orWhere(function ($q) {
                                $q->where('type', 'adjustment')
                                ->where('quantity', '<', 0);
                            });
                        });
                    }
                ], 'quantity')
                // Final
                ->withSum([
                    'inventory_transactions as final_quantity' => function ($q) use ($storeId, $warehouseId, $toDate) {
                        $q->when($warehouseId, fn($q) => $q->where('warehouseId', $warehouseId));
                        if ($toDate) {
                            $q->where(
                                'created_at',
                                '<=',
                                Carbon::parse($toDate)->endOfDay()
                            );
                        }
                    }
                ], 'quantity')
                ->orderByDesc('final_quantity');
            }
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
            // =========================
            // Initial Quantity
            // =========================
            ->withSum([
                'inventory_transactions as initial_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate) {
                    
                    if ($warehouseId) {
                        $q->where('warehouseId', $warehouseId);
                    }
                    if ($fromDate) {
                        $q->where(
                            'created_at',
                            '<',
                            Carbon::parse($fromDate)->startOfDay()
                        );
                    }
                }
            ], 'quantity')
            // =========================
            // Added Quantity
            // =========================
            ->withSum([
                'inventory_transactions as added_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                    
                    if ($warehouseId) {
                        $q->where('warehouseId', $warehouseId);
                    }
                    if ($fromDate && $toDate) {
                        $q->whereBetween('created_at', [
                            Carbon::parse($fromDate)->startOfDay(),
                            Carbon::parse($toDate)->endOfDay()
                        ]);
                    }
                    $q->where(function ($query) {
                        $query->whereIn('type', [
                            'receive',
                            'transfer_in',
                            'return'
                        ])
                        ->orWhere(function ($q) {
                            $q->where('type', 'adjustment')
                                ->where('quantity', '>', 0);
                        });
                    });
                }
            ], 'quantity')
            // =========================
            // Sold Quantity
            // =========================
            ->withSum([
                'inventory_transactions as sold_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                    
                    if ($warehouseId) {
                        $q->where('warehouseId', $warehouseId);
                    }
                    if ($fromDate && $toDate) {
                        $q->whereBetween('created_at', [
                            Carbon::parse($fromDate)->startOfDay(),
                            Carbon::parse($toDate)->endOfDay()
                        ]);
                    }
                    $q->where('type', 'sale');
                }
            ], 'quantity')
            // =========================
            // Defective Quantity
            // =========================
            ->withSum([
                'inventory_transactions as defective_quantity' => function ($q) use ($storeId, $warehouseId, $fromDate, $toDate) {
                    
                    if ($warehouseId) {
                        $q->where('warehouseId', $warehouseId);
                    }
                    if ($fromDate && $toDate) {
                        $q->whereBetween('created_at', [
                            Carbon::parse($fromDate)->startOfDay(),
                            Carbon::parse($toDate)->endOfDay()
                        ]);
                    }
                    $q->where(function ($query) {
                        $query->whereIn('type', [
                            'damage',
                            'waste'
                        ])
                        ->orWhere(function ($q) {
                            $q->where('type', 'adjustment')
                                ->where('quantity', '<', 0);
                        });
                    });
                }
            ], 'quantity')
            // =========================
            // Final Quantity
            // =========================
            ->withSum([
                'inventory_transactions as final_quantity' => function ($q) use ($storeId, $warehouseId, $toDate) {
                    
                    if ($warehouseId) {
                        $q->where('warehouseId', $warehouseId);
                    }
                    if ($toDate) {
                        $q->where(
                            'created_at',
                            '<=',
                            Carbon::parse($toDate)->endOfDay()
                        );
                    }
                }
            ], 'quantity')
            ->orderByDesc('final_quantity')
            ->paginate(request('pageSize', 10));

        $data->getCollection()->transform(function ($item) {
            $item->categoryName = optional($item->category)->title;
            $images = json_decode($item->images, true);
            $item->productImage = $images[0] ?? '';
            $item->isChild = false;
            $item->initial_quantity = (float) $item->initial_quantity;
            $item->added_quantity = (float) $item->added_quantity;
            $item->sold_quantity = abs((float) $item->sold_quantity);
            $item->defective_quantity = abs((float) $item->defective_quantity);
            $item->final_quantity = (float) $item->final_quantity;
            if(count($item->variations) > 0) {
                $item->variations->transform(function ($variation) {
                    $variation->name = implode(", ", array_filter([
                        optional($variation->color)->name,
                        optional($variation->shape)->name,
                        optional($variation->size)->name,
                        optional($variation->carat)->name
                    ]));
                    $variation->initial_quantity = (float) $variation->initial_quantity;
                    $variation->added_quantity = (float) $variation->added_quantity;
                    $variation->sold_quantity = abs((float) $variation->sold_quantity);
                    $variation->defective_quantity = abs((float) $variation->defective_quantity);
                    $variation->final_quantity = (float) $variation->final_quantity;
                    $variation->isChild = true;
                    return $variation;
                });

                $item->children = $item->variations;
            }
            return $item;
        });

        return $data;
    }

    public function headings(): array
    {
        return [
            'SKU',
            'Product Name',
            'Initial Qty',
            'Added Qty',
            'Sold Qty',
            'Defective Qty',
            'Final Qty',
            'Variations'
        ];
    }

    public function map($item): array
    {
        return [
            $item->sku,
            $item->name,
            $item->initial_quantity,
            $item->added_quantity,
            $item->sold_quantity,
            $item->defective_quantity,
            $item->final_quantity,
            $item->variations->map(function ($variation) {
                return sprintf(
                    "%s (Initial:%s Added:%s Sold:%s Damage:%s Final:%s)",
                    $variation->name,
                    $variation->initial_quantity,
                    $variation->added_quantity,
                    $variation->sold_quantity,
                    $variation->defective_quantity,
                    $variation->final_quantity
                );

            })->implode(', ')
        ];
    }
}
