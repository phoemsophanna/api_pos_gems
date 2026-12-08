<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index(Request $request)
    {
        $fromDate = $request->query('fromDate');
        $toDate = $request->query('toDate');
        $period = $request->query('period', 'monthly'); // weekly | monthly | yearly
        $statsYear = (int) $request->query('year', Carbon::now()->year);

        $start = $fromDate ? Carbon::parse($fromDate)->startOfDay() : null;
        $end = $toDate ? Carbon::parse($toDate)->endOfDay() : null;

        // 1. Stat Cards (filtered by date range if provided)
        $ordersQuery = Order::query()
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->when($start && $end, fn($q) => $q->whereBetween('created_at', [$start, $end]));

        $purchasesQuery = PurchaseOrder::query()
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->when($start && $end, fn($q) => $q->whereBetween('orderDate', [$start->toDateString(), $end->toDateString()]));

        $totalSales = (float) (clone $ordersQuery)->sum('grandTotal');
        $totalOrders = (int) (clone $ordersQuery)->count();
        $todayOrders = (int) Order::query()
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->whereDate('created_at', Carbon::today())
            ->count();
        $totalPurchase = (float) (clone $purchasesQuery)->sum('grandTotal');
        $profit = $totalSales - $totalPurchase;

        $invoiceDue = (float) (clone $ordersQuery)
            ->whereIn('paymentStatus', ['unpaid', 'partial_paid'])
            ->sum('remainDue');

        // 2. Sales & Purchase Chart (Weekly = last 7 days ending today / Monthly = days 1..N of month / Yearly = 12 months)
        $chartCategories = [];
        $chartSales = [];
        $chartPurchases = [];

        if ($period === 'weekly') {
            for ($i = 6; $i >= 0; $i--) {
                $day = Carbon::today()->subDays($i);
                $chartCategories[] = $day->format('d M');
                $daySales = (float) Order::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereDate('created_at', $day->toDateString())
                    ->sum('grandTotal');
                $dayPurchase = (float) PurchaseOrder::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereDate('orderDate', $day->toDateString())
                    ->sum('grandTotal');
                $chartSales[] = round($daySales, 2);
                $chartPurchases[] = round($dayPurchase, 2);
            }
        } elseif ($period === 'monthly') {
            $refDate = $end ? (clone $end) : Carbon::now();
            $daysInMonth = $refDate->daysInMonth;
            $targetYear = $refDate->year;
            $targetMonth = $refDate->month;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dateStr = Carbon::create($targetYear, $targetMonth, $d)->toDateString();
                $chartCategories[] = (string) $d;
                $daySales = (float) Order::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereDate('created_at', $dateStr)
                    ->sum('grandTotal');
                $dayPurchase = (float) PurchaseOrder::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereDate('orderDate', $dateStr)
                    ->sum('grandTotal');
                $chartSales[] = round($daySales, 2);
                $chartPurchases[] = round($dayPurchase, 2);
            }
        } else {
            // yearly = 12 months (Jan - Dec)
            $targetYear = $start ? $start->year : Carbon::now()->year;
            $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            foreach ($months as $idx => $label) {
                $chartCategories[] = $label;
                $mSales = (float) Order::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereYear('created_at', $targetYear)
                    ->whereMonth('created_at', $idx + 1)
                    ->sum('grandTotal');
                $mPurchase = (float) PurchaseOrder::whereNotIn('status', ['cancelled', 'returned'])
                    ->whereYear('orderDate', $targetYear)
                    ->whereMonth('orderDate', $idx + 1)
                    ->sum('grandTotal');
                $chartSales[] = round($mSales, 2);
                $chartPurchases[] = round($mPurchase, 2);
            }
        }

        // 3. Sales Statistics (Monthly Revenue vs Purchases for selected year)
        $statsCategories = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $statsRevenue = [];
        $statsExpense = [];
        foreach ($statsCategories as $idx => $mLabel) {
            $rev = (float) Order::whereNotIn('status', ['cancelled', 'returned'])
                ->whereYear('created_at', $statsYear)
                ->whereMonth('created_at', $idx + 1)
                ->sum('grandTotal');
            $exp = (float) PurchaseOrder::whereNotIn('status', ['cancelled', 'returned'])
                ->whereYear('orderDate', $statsYear)
                ->whereMonth('orderDate', $idx + 1)
                ->sum('grandTotal');
            $statsRevenue[] = round($rev, 2);
            $statsExpense[] = -1 * round($exp, 2);
        }

        // 4. Top Selling Products
        $topProducts = OrderItem::query()
            ->select(
                'order_items.productId',
                DB::raw('MAX(order_items.productName) as name'),
                DB::raw('MAX(order_items.productImage) as image'),
                DB::raw('MAX(order_items.unitCost) as price'),
                DB::raw('SUM(order_items.qty) as totalQty'),
                DB::raw('SUM(order_items.totalCost) as totalAmount')
            )
            ->join('orders', 'orders.id', '=', 'order_items.orderId')
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->when($start && $end, fn($q) => $q->whereBetween('orders.created_at', [$start, $end]))
            ->groupBy('order_items.productId')
            ->orderByDesc('totalQty')
            ->limit(5)
            ->get();

        // 5. Low Stock Products
        $lowStockProducts = DB::table('products')
            ->leftJoin('stocks', 'stocks.productId', '=', 'products.id')
            ->whereNull('products.deleted_at')
            ->where('products.isActive', true)
            ->select(
                'products.id',
                'products.name',
                'products.sku',
                'products.images',
                'products.qtyAlert',
                DB::raw('COALESCE(SUM(stocks.quantity), 0) as stockQty')
            )
            ->groupBy('products.id', 'products.name', 'products.sku', 'products.images', 'products.qtyAlert')
            ->havingRaw('COALESCE(SUM(stocks.quantity), 0) <= CASE WHEN products.qtyAlert > 0 THEN products.qtyAlert ELSE 5 END')
            ->orderBy('stockQty', 'asc')
            ->limit(5)
            ->get()
            ->map(function ($p) {
                $imgs = json_decode($p->images, true) ?: [];
                $p->image = $imgs[0] ?? null;
                $p->stockQty = (int) $p->stockQty;
                return $p;
            });

        // 6. Recent Transactions (Orders)
        $recentTransactions = Order::query()
            ->when($start && $end, fn($q) => $q->whereBetween('created_at', [$start, $end]))
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function ($o) {
                $customer = Customer::find($o->customerId);
                return [
                    'id' => $o->id,
                    'orderNumber' => $o->orderNumber,
                    'date' => Carbon::parse($o->created_at)->format('d M Y'),
                    'customerName' => $customer ? $customer->customerName : 'Walk-in Customer',
                    'status' => $o->status,
                    'paymentStatus' => $o->paymentStatus,
                    'grandTotal' => (float) $o->grandTotal,
                ];
            });

        // 7. Top Customers (includes Walk-in Customer + unpaid customers, sorted by total paid, limit 6)
        $orderCustomerStats = Order::query()
            ->select(
                'orders.customerId',
                DB::raw('COUNT(orders.id) as totalOrders'),
                DB::raw('SUM(orders.grandTotal) as totalAmount'),
                DB::raw("SUM(CASE WHEN orders.paymentStatus = 'paid' THEN orders.grandTotal WHEN orders.paymentStatus = 'partial_paid' THEN GREATEST(0, orders.grandTotal - orders.remainDue) ELSE 0 END) as totalPaid")
            )
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->when($start && $end, fn($q) => $q->whereBetween('orders.created_at', [$start, $end]))
            ->groupBy('orders.customerId')
            ->get();

        $customerEntries = collect();
        $seenCustomerIds = [];

        foreach ($orderCustomerStats as $row) {
            if (empty($row->customerId)) {
                $customerEntries->push([
                    'id' => 'walk-in',
                    'name' => 'Walk-in Customer',
                    'isWalkIn' => true,
                    'phone' => '',
                    'totalOrders' => (int) $row->totalOrders,
                    'totalAmount' => (float) $row->totalAmount,
                    'totalPaid' => (float) $row->totalPaid,
                ]);
            } else {
                $seenCustomerIds[] = $row->customerId;
                $customer = Customer::find($row->customerId);
                $customerEntries->push([
                    'id' => $row->customerId,
                    'name' => $customer ? $customer->customerName : 'Unknown',
                    'isWalkIn' => false,
                    'phone' => $customer ? $customer->phone : '',
                    'totalOrders' => (int) $row->totalOrders,
                    'totalAmount' => (float) $row->totalAmount,
                    'totalPaid' => (float) $row->totalPaid,
                ]);
            }
        }

        if ($customerEntries->count() < 6) {
            $remainingCustomers = Customer::whereNotIn('id', $seenCustomerIds)
                ->orderBy('customerName', 'asc')
                ->limit(6 - $customerEntries->count())
                ->get();

            foreach ($remainingCustomers as $cust) {
                $customerEntries->push([
                    'id' => $cust->id,
                    'name' => $cust->customerName,
                    'isWalkIn' => false,
                    'phone' => $cust->phone ?? '',
                    'totalOrders' => 0,
                    'totalAmount' => 0.0,
                    'totalPaid' => 0.0,
                ]);
            }
        }

        $topCustomers = $customerEntries
            ->sort(function ($a, $b) {
                if ($b['totalPaid'] !== $a['totalPaid']) {
                    return $b['totalPaid'] <=> $a['totalPaid'];
                }
                if ($b['totalAmount'] !== $a['totalAmount']) {
                    return $b['totalAmount'] <=> $a['totalAmount'];
                }
                return $b['totalOrders'] <=> $a['totalOrders'];
            })
            ->take(6)
            ->values();

        // 8. Top Categories
        $topCategories = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.orderId')
            ->join('products', 'products.id', '=', 'order_items.productId')
            ->join('categories', 'categories.id', '=', 'products.categoryId')
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->when($start && $end, fn($q) => $q->whereBetween('orders.created_at', [$start, $end]))
            ->select(
                'categories.id',
                'categories.title as name',
                DB::raw('SUM(order_items.qty) as totalSales'),
                DB::raw('SUM(order_items.totalCost) as totalAmount')
            )
            ->groupBy('categories.id', 'categories.title')
            ->orderByDesc('totalSales')
            ->limit(3)
            ->get();

        $totalCategories = Category::where('isActive', true)->count();
        $totalProducts = Product::where('isActive', true)->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'stats' => [
                    'totalSales' => $totalSales,
                    'totalPurchase' => $totalPurchase,
                    'profit' => $profit,
                    'invoiceDue' => $invoiceDue,
                    'totalOrders' => $totalOrders,
                    'todayOrders' => $todayOrders,
                ],
                'salesPurchaseChart' => [
                    'period' => $period,
                    'categories' => $chartCategories,
                    'sales' => $chartSales,
                    'purchases' => $chartPurchases,
                    'periodTotalSales' => array_sum($chartSales),
                    'periodTotalPurchases' => array_sum($chartPurchases),
                ],
                'salesStatisticsChart' => [
                    'year' => $statsYear,
                    'categories' => $statsCategories,
                    'revenue' => $statsRevenue,
                    'expense' => $statsExpense,
                    'totalRevenue' => array_sum($statsRevenue),
                    'totalExpense' => abs(array_sum($statsExpense)),
                ],
                'topProducts' => $topProducts,
                'lowStockProducts' => $lowStockProducts,
                'recentTransactions' => $recentTransactions,
                'topCustomers' => $topCustomers,
                'topCategories' => $topCategories,
                'counts' => [
                    'totalCategories' => $totalCategories,
                    'totalProducts' => $totalProducts,
                ],
            ],
        ], 200);
    }
}
