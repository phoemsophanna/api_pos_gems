<?php

namespace App\Http\Controllers\Report;

use App\Exports\StockReportExcel;
use App\Http\Controllers\Controller;
use App\Models\StockTransfer;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class StockReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = $request->input('query', '');
        $warehouseId = $request->input('warehouseId');
        $fromDate = $request->input('fromDate');
        $toDate = $request->input('toDate');
        $pageSize = $request->input('pageSize', 10);

        $data = StockTransfer::query()

            // Search
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('transferRef', 'like', "%{$search}%");
                });
            })

            // Warehouse filter
            ->when($warehouseId, function ($q) use ($warehouseId) {
                $q->where(function ($query) use ($warehouseId) {
                    $query->where('fromWarehouseId', $warehouseId);
                });
            })

            // From date
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereDate('created_at', '>=', $fromDate);
            })

            // To date
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereDate('created_at', '<=', $toDate);
            })

            ->orderBy('id', 'desc')
            ->paginate($pageSize);

        $data->each(function ($query) {
            $fromWarehouse = Warehouse::find($query->fromWarehouseId);
            $query->fromWarehouse = $fromWarehouse
                ? $fromWarehouse->name
                : 'Unknown';
            $toWarehouse = Warehouse::find($query->toWarehouseId);
            $query->toWarehouse = $toWarehouse
                ? $toWarehouse->name
                : 'Unknown';
            $query->date = Carbon::parse($query->created_at)
                ->format('D, d M Y H:i A');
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
            ]);

            return $this->excel->download(
                new StockReportExcel($filters),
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
        $warehouses = Warehouse::where("isActive", true)->get();
        $warehouses->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        return response()->json([
            "status" => "success",
            "data" => [
                "warehouses" => $warehouses
            ]
        ], 200);
    }
}
