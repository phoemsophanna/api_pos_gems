<?php

namespace App\Http\Controllers\Report;

use App\Exports\StockHistoryReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\Store;
use App\Models\Carat;
use App\Models\Color;
use App\Models\Shape;
use App\Models\Size;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class StockHistoryReportController extends Controller
{

    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = request('query', '');
        $storeId = request('storeId');
        $warehouseId = request('warehouseId');
        $categoryId = request('categoryId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');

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

        return response()->json($data, 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "fromDate",
                "toDate",
                "warehouseId",
                "categoryId"
            ]);

            return $this->excel->download(
                new StockHistoryReportExcel($filters),
                'users_' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (\Exception $e) {
            Log::error('Export Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function dropdown()
    {
        $stores = Store::where("isActive", true)->get();
        $stores->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $category = Category::where("isActive", true)->get();
        $category->each(function ($query) {
            $query->value = $query->id;
            $query->label = "{$query->title}";
        });

        $warehouse = Warehouse::where("isActive", true)->get();
        $warehouse->each(function ($query) {
            $query->value = $query->id;
            $query->label = "{$query->name}";
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "stores" => $stores,
                "categories" => $category,
                "warehouses" => $warehouse
            ]
        ], 200);
    }
}
