<?php

namespace App\Http\Controllers\Report;

use App\Exports\IncomeExpenseReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class IncomeExpenseReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }
    private function buildReportQuery(Request $request): Builder
    {
        $storeId = $request->input('storeId');
        $fromDate = $request->input('fromDate');
        $toDate = $request->input('toDate');

        $income = DB::table('orders')
            ->leftJoin('stores', 'orders.storeId', '=', 'stores.id')
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->when($storeId, fn($query) => $query->where('orders.storeId', $storeId))
            ->when($fromDate, fn($query) => $query->whereDate('orders.created_at', '>=', $fromDate))
            ->when($toDate, fn($query) => $query->whereDate('orders.created_at', '<=', $toDate))
            ->selectRaw("'Income' as entryType")
            ->addSelect([
                DB::raw("'Order' as source"),
                DB::raw('orders.id as recordId'),
                DB::raw('orders.orderNumber as reference'),
                DB::raw('orders.created_at as date'),
                DB::raw("COALESCE(stores.name, 'Unknown') as store"),
                DB::raw('orders.grandTotal as amount'),
            ]);

        $expenses = DB::table('purchase_orders')
            ->leftJoin('stores', 'purchase_orders.storeId', '=', 'stores.id')
            ->whereNotIn('purchase_orders.status', ['cancelled', 'returned'])
            ->when($storeId, function ($query) use ($storeId) {
                $query->where(function ($storeQuery) use ($storeId) {
                    $storeQuery->where('purchase_orders.storeId', $storeId)
                        ->orWhere('purchase_orders.warehouseId', function ($warehouseQuery) use ($storeId) {
                            $warehouseQuery->select('warehouseId')
                                ->from('stores')
                                ->where('id', $storeId);
                        });
                });
            })
            ->when($fromDate, fn($query) => $query->whereDate('purchase_orders.orderDate', '>=', $fromDate))
            ->when($toDate, fn($query) => $query->whereDate('purchase_orders.orderDate', '<=', $toDate))
            ->selectRaw("'Expense' as entryType")
            ->addSelect([
                DB::raw("'Purchase' as source"),
                DB::raw('purchase_orders.id as recordId'),
                DB::raw('purchase_orders.poNumber as reference'),
                DB::raw('purchase_orders.orderDate as date'),
                DB::raw("COALESCE(stores.name, (SELECT name FROM stores AS warehouse_stores WHERE warehouse_stores.warehouseId = purchase_orders.warehouseId ORDER BY id LIMIT 1), 'Unknown') as store"),
                DB::raw('purchase_orders.grandTotal as amount'),
            ]);

        return $income->unionAll($expenses);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'fromDate' => ['nullable', 'date'],
            'toDate' => ['nullable', 'date', 'after_or_equal:fromDate'],
            'storeId' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'pageSize' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $records = $this->buildReportQuery($request);
        $summary = DB::query()
            ->fromSub(clone $records, 'income_expense')
            ->selectRaw("COALESCE(SUM(CASE WHEN entryType = 'Income' THEN amount ELSE 0 END), 0) as totalIncome")
            ->selectRaw("COALESCE(SUM(CASE WHEN entryType = 'Expense' THEN amount ELSE 0 END), 0) as totalExpense")
            ->first();

        $paginated = DB::query()
            ->fromSub($records, 'income_expense')
            ->orderByDesc('date')
            ->orderByDesc('recordId')
            ->orderByDesc('entryType')
            ->paginate(
                $filters['pageSize'] ?? 10,
                ['*'],
                'page',
                $filters['page'] ?? 1
            );

        $totalIncome = (float) $summary->totalIncome;
        $totalExpense = (float) $summary->totalExpense;

        return response()->json([
            'data' => $paginated->items(),
            'current_page' => $paginated->currentPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
            'last_page' => $paginated->lastPage(),
            'summary' => [
                'totalIncome' => $totalIncome,
                'totalExpense' => $totalExpense,
                'netTotal' => $totalIncome - $totalExpense,
            ],
        ]);
    }

    public function dropdown()
    {
        $stores = Store::query()
            ->where('isActive', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn(Store $store) => [
                'value' => $store->id,
                'label' => $store->name,
            ]);

        return response()->json([
            'data' => [
                'stores' => $stores,
            ],
        ]);
    }

    public function exportExcel(Request $request)
    {
        try {
            $request->validate([
                'fromDate' => ['nullable', 'date'],
                'toDate' => ['nullable', 'date', 'after_or_equal:fromDate'],
                'storeId' => ['nullable', 'integer'],
            ]);

            $records = $this->buildReportQuery($request);
            $summaryRow = DB::query()
                ->fromSub(clone $records, 'income_expense')
                ->selectRaw("COALESCE(SUM(CASE WHEN entryType = 'Income' THEN amount ELSE 0 END), 0) as totalIncome")
                ->selectRaw("COALESCE(SUM(CASE WHEN entryType = 'Expense' THEN amount ELSE 0 END), 0) as totalExpense")
                ->first();

            $rows = DB::query()
                ->fromSub($records, 'income_expense')
                ->orderByDesc('date')
                ->orderByDesc('recordId')
                ->orderByDesc('entryType')
                ->get()
                ->all();

            $totalIncome = (float) ($summaryRow->totalIncome ?? 0);
            $totalExpense = (float) ($summaryRow->totalExpense ?? 0);

            return $this->excel->download(
                new IncomeExpenseReportExcel($rows, [
                    'totalIncome' => $totalIncome,
                    'totalExpense' => $totalExpense,
                    'netTotal' => $totalIncome - $totalExpense,
                ]),
                'income_expense_report_' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (\Exception $e) {
            Log::error('Income Expense Export Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
