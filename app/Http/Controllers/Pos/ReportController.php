<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Customer;
use App\Models\Waiter;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function index(Request $req) {
        $search = request("query", "");
        $status = request("status", null);
        $sorting = request("sorting", "desc");
        $return = request("returns", 0);
        $waiterId = request("waiterId", null);
        $dateRange = request("date", null);

        $data = Order::where(function ($query) use ($search) {
            $query->where("orderNumber", "LIKE", "%$search%");
        })->when($status == "draft", function ($query) {
            $query->where("status", "draft");
        })->when($status == "pending", function ($query) {
            $query->where("status", "pending");
        })->when($status == "confirmed", function ($query) {
            $query->where("status", "confirmed");
        })->when($status == "completed", function ($query) {
            $query->where("status", "completed");
        })->when($status == "cancelled", function ($query) {
            $query->where("status", "cancelled");
        })->when($status == "returned", function ($query) {
            $query->where("status", "returned");
        })->when($waiterId != null, function ($query) use ($waiterId) {
            $query->where("waiterId", $waiterId);
        })->when($dateRange, function ($query) use ($dateRange) {
            [$startDate, $endDate] = explode(' - ', $dateRange);
            $query->whereBetween('created_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        })->orderBy('created_at', $sorting)->paginate(request('per_page', 10));

        $data->each(function ($query) {
            $query->orderDate = Carbon::parse($query->created_at)->format("d-m-Y h:i A");
            $query->customer = Customer::find($query->customerId);
        });

        $filterStatus = $this->buildFilterStatus($waiterId, $dateRange, $search);

        $totalCommission = null;
        if($waiterId){
            $totalCommission = Order::when($search !== "", function ($query) use ($search) {
                $query->where("orderNumber", "LIKE", "%$search%");
            })->when($dateRange, function ($query) use ($dateRange) {
                [$startDate, $endDate] = explode(' - ', $dateRange);
                $query->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            })->when($waiterId != null, function ($query) use ($waiterId) {
                $query->where("waiterId", $waiterId);
            })->where("paymentStatus", "paid")->selectRaw("
                SUM(
                    CASE 
                        WHEN commission_type = 'percentage' 
                        THEN (commission_value * grandTotal) / 100
                        ELSE commission_value
                    END
                ) as total_commission
            ")
            ->value('total_commission');
        }

        return response()->json(["model" => $data, "filterStatus" => $filterStatus, "totalCommission" => $totalCommission]);
    }

    public function filterStatus(Request $req)
    {
        return $this->buildFilterStatus(
            $req->input('waiterId', null),
            $req->input('date', null),
            $req->input('query', '')
        );
    }

    private function buildFilterStatus($waiterId = null, $dateRange = null, $search = "")
    {
        $stats = Order::selectRaw('status, COUNT(*) as total, COALESCE(SUM(grandTotal), 0) as totalAmount')
            ->when($search !== "" && $search !== null, function ($query) use ($search) {
                $query->where("orderNumber", "LIKE", "%$search%");
            })
            ->when($waiterId != null, function ($query) use ($waiterId) {
                $query->where("waiterId", $waiterId);
            })
            ->when($dateRange, function ($query) use ($dateRange) {
                [$startDate, $endDate] = explode(' - ', $dateRange);
                $query->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            })
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $pendingCount   = (int) ($stats['pending']->total ?? 0);
        $draftCount     = (int) ($stats['draft']->total ?? 0);
        $confirmedCount = (int) ($stats['confirmed']->total ?? 0);
        $completedCount = (int) ($stats['completed']->total ?? 0);
        $returnedCount  = (int) ($stats['returned']->total ?? 0);
        $cancelledCount = (int) ($stats['cancelled']->total ?? 0);

        $pendingAmount   = (float) ($stats['pending']->totalAmount ?? 0);
        $draftAmount     = (float) ($stats['draft']->totalAmount ?? 0);
        $confirmedAmount = (float) ($stats['confirmed']->totalAmount ?? 0);
        $completedAmount = (float) ($stats['completed']->totalAmount ?? 0);
        $returnedAmount  = (float) ($stats['returned']->totalAmount ?? 0);
        $cancelledAmount = (float) ($stats['cancelled']->totalAmount ?? 0);

        return response()->json([
            'pending'         => $pendingCount,
            'draft'           => $draftCount,
            'confirmed'       => $confirmedCount,
            'completed'       => $completedCount,
            'returned'        => $returnedCount,
            'cancelled'       => $cancelledCount,
            'totalOrders'     => $pendingCount + $draftCount + $confirmedCount + $completedCount + $returnedCount + $cancelledCount,
            'pendingAmount'   => $pendingAmount,
            'draftAmount'     => $draftAmount,
            'confirmedAmount' => $confirmedAmount,
            'completedAmount' => $completedAmount,
            'returnedAmount'  => $returnedAmount,
            'cancelledAmount' => $cancelledAmount,
            'totalAmount'     => $pendingAmount + $draftAmount + $confirmedAmount + $completedAmount + $returnedAmount + $cancelledAmount,
        ]);
    }
}
