<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exports\CommissionReportExcel;
use App\Models\Waiter;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class CommissionReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $search = request("query", "");
        $fromDate = request("fromDate");
        $toDate = request("toDate");
        $data = Waiter::with('orders')
            ->withSum([
                'orders as commission_total' => function ($query) use ($fromDate, $toDate) {
                    $query->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                        $q->whereBetween('created_at', [
                            Carbon::parse($fromDate)->startOfDay(),
                            Carbon::parse($toDate)->endOfDay(),
                        ]);
                    })->where("paymentStatus", "paid");
                }
            ], 'commission_amount')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('firstName', 'like', "%{$search}%")
                        ->orWhere('lastName', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('commission_total')
            ->paginate(request('pageSize', 10));

        $totalCommission = Order::where("paymentStatus", "paid")
            ->when($fromDate && $toDate, function ($query) use ($fromDate, $toDate) {
                $query->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            })->when($search, function ($query) use ($search) {
                $query->whereHas('waiter', function ($q) use ($search) {
                    $q->where('firstName', 'like', "%{$search}%")
                        ->orWhere('lastName', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->sum('commission_amount');

        return response()->json([
            'model' => $data,
            'totalCommission' => $totalCommission
        ], 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "fromDate",
                "toDate"
            ]);

            return $this->excel->download(
                new CommissionReportExcel($filters),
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
}
