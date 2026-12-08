<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Waiter;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $req) {
        $dateRange = request("date", null);
        $orderQuery = Order::query();
        $orderItemQuery = OrderItem::query();
        $user = auth()->user();

        if ($user && $user->id != 1) {
            $waiter = Waiter::where('userId', $user->id)->first();

            if ($waiter) {
                $waiterId = $waiter->id;
                $orderQuery->where('waiterId', $waiterId);
                $orderItemQuery->whereHas('order', function ($query) use ($waiterId) {
                    $query->where('waiterId', $waiterId);
                });
            } else {
                $orderQuery->whereRaw('1 = 0');
                $orderItemQuery->whereRaw('1 = 0');
            }
        }

        if ($dateRange) {
            [$startDate, $endDate] = explode(' - ', $dateRange);
            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->endOfDay();

            $orderQuery->whereBetween('created_at', [$start, $end]);
            $orderItemQuery->whereHas('order', function ($query) use ($start, $end) {
                $query->whereBetween('created_at', [$start, $end]);
            });
        }

        $totalOrderDay = [];
        $totalOrderMonth = [];

        $baseOrderQuery = Order::query();
        if ($user && $user->id != 1) {
            $waiter = Waiter::where('userId', $user->id)->first();
            if ($waiter) {
                $baseOrderQuery->where('waiterId', $waiter->id);
            } else {
                $baseOrderQuery->whereRaw('1 = 0');
            }
        }

        if ($dateRange) {
            $baseOrderQuery->whereBetween('created_at', [$start, $end]);
        }

        $dayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        foreach ($dayLabels as $index => $dayLabel) {
            $dayQuery = (clone $baseOrderQuery)
                ->whereIn('status', ['completed', 'confirmed'])
                ->whereIn('paymentStatus', ['paid', 'partial_paid'])
                ->whereRaw('DAYOFWEEK(created_at) = ?', [$index + 2]);
            $count = (float) $dayQuery->sum('grandTotal');

            $totalOrderDay[] = [
                'date' => $dayLabel,
                'month' => $dayLabel,
                'label' => $dayLabel,
                'value' => $count,
            ];
        }

        $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $year = $dateRange ? $start->format('Y') : Carbon::now()->format('Y');

        foreach ($monthNames as $index => $monthName) {
            $monthQuery = (clone $baseOrderQuery)
                ->whereIn('status', ['completed', 'confirmed'])
                ->whereIn('paymentStatus', ['paid', 'partial_paid'])
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $index + 1);

            $totalOrderMonth[] = [
                'month' => $monthName,
                'label' => $monthName,
                'value' => (float) $monthQuery->sum('grandTotal'),
            ];
        }

        $totalSales = (float) (clone $orderQuery)->whereIn('status', ['completed', 'confirmed'])
            ->whereIn('paymentStatus', ['paid', 'partial_paid'])
            ->sum('grandTotal');

        $totalHold = (float) (clone $orderQuery)->where('status', 'draft')->sum('grandTotal');

        $totalPrepaid = (float) (clone $orderQuery)->where('paymentStatus', 'partial_paid')->count();

        $totalCommission = (float) (clone $orderQuery)->where('paymentStatus', 'paid')->sum("commission_amount");

        $topSellingItems = (clone $orderItemQuery)->selectRaw('productId, productName, SUM(qty) as total_qty')
            ->groupBy('productId', 'productName')
            ->orderByDesc('total_qty')
            ->limit(6)
            ->get();

        $topSellingItemPayload = $topSellingItems->map(function ($item) {
            return [
                'productId' => $item->productId,
                'productName' => $item->productName,
                'totalQty' => (int) $item->total_qty,
            ];
        })->values()->all();

        return response()->json([
            "totalSales" => $totalSales,
            "totalHold" => $totalHold,
            "totalPrepaid" => $totalPrepaid,
            "totalCommission" => $totalCommission,
            "totalOrderDay" => $totalOrderDay,
            "totalOrderMonth" => $totalOrderMonth,
            "topSellingItem" => $topSellingItemPayload
        ], 200);
    }
}
