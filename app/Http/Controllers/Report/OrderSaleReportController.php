<?php

namespace App\Http\Controllers\Report;

use App\Exports\OrderSaleReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Store;
use App\Models\Waiter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class OrderSaleReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    private function _buildOrderQuery()
    {
        $search = request('query', '');
        $storeId = request('storeId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');
        $status = request('status');
        $paymentStatus = request('paymentStatus');
        $billerId = request('billerId');
        $customerId = request('customerId');

        return Order::query()
            ->when($storeId != null && $storeId !== '', fn($q) => $q->where('storeId', $storeId))
            ->when($billerId != null && $billerId !== '', fn($q) => $q->where('waiterId', $billerId))
            ->when($customerId != null && $customerId !== '', fn($q) => $q->where('customerId', $customerId))
            ->when($status != null && $status !== '', fn($q) => $q->where('status', $status))
            ->when($paymentStatus != null && $paymentStatus !== '', fn($q) => $q->where('paymentStatus', $paymentStatus))
            ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                $startDate = Carbon::parse($fromDate)->startOfDay();
                $endDate = Carbon::parse($toDate)->endOfDay();
                $q->whereBetween('created_at', [$startDate, $endDate]);
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('orderNumber', 'LIKE', "%{$search}%");
                });
            });
    }

    public function index(Request $request)
    {
        $data = $this->_buildOrderQuery()
            ->orderByDesc('id')
            ->paginate(request('pageSize', 10));

        $data->each(function ($order) {
            $order->orderDate = Carbon::parse($order->created_at)->format('Y-m-d H:i A');
            $biller = Waiter::find($order->waiterId);
            $order->biller = $biller
                ? trim(($biller->code ? $biller->code . ' - ' : '') . $biller->firstName . ' ' . $biller->lastName)
                : 'Unknown';
            $order->billerObj = $biller;

            $customer = Customer::find($order->customerId);
            $order->customer = $customer ? $customer->customerName : null;
            $order->customerPhone = $customer ? $customer->phone : null;
            $order->customerObj = $customer;

            $order->subtotal = (float) ($order->subtotal ?? 0);
            $order->discountAmount = $order->discountType === 'PERCENTAGE'
                ? ($order->subtotal * ((float) ($order->discount ?? 0) / 100.0))
                : (float) ($order->discount ?? 0);
            $order->tax = (float) ($order->orderTaxAmount ?? 0);
            $order->grandTotal = (float) ($order->grandTotal ?? 0);
            if ($order->paymentStatus === 'paid') {
                $order->remainDue = 0.0;
            } elseif ($order->paymentStatus === 'unpaid') {
                $order->remainDue = (float) (($order->remainDue ?? 0) > 0 ? $order->remainDue : $order->grandTotal);
            } else {
                $order->remainDue = (float) ($order->remainDue ?? 0);
            }
        });

        return response()->json($data, 200);
    }

    public function dashboard(Request $request)
    {
        $query = $this->_buildOrderQuery();

        $totalOrders = (clone $query)->count();
        $totalAmount = (float) (clone $query)->sum('grandTotal');
        $paidOrdersSum = (float) (clone $query)->where('paymentStatus', 'paid')->sum('grandTotal');
        $partialOrders = (clone $query)->where('paymentStatus', 'partial_paid')->get(['grandTotal', 'remainDue']);
        $partialPaidSum = $partialOrders->reduce(function ($acc, $o) {
            return $acc + max(0, (float) $o->grandTotal - (float) $o->remainDue);
        }, 0.0);

        $totalPaid = $paidOrdersSum + $partialPaidSum;
        $unpaidFullSum = (float) (clone $query)->where('paymentStatus', 'unpaid')->sum('grandTotal');
        $partialDueSum = (float) (clone $query)->where('paymentStatus', 'partial_paid')->sum('remainDue');
        $totalUnpaid = $unpaidFullSum + $partialDueSum;

        return response()->json([
            'totalOrders' => $totalOrders,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalUnpaid' => $totalUnpaid,
        ], 200);
    }

    public function exportExcel(Request $request)
    {
        try {
            $filters = $request->only([
                'query',
                'storeId',
                'fromDate',
                'toDate',
                'status',
                'paymentStatus',
                'billerId',
                'customerId',
            ]);

            return $this->excel->download(
                new OrderSaleReportExcel($filters),
                'sales_report_' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (\Exception $e) {
            Log::error('Export Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function dropdown()
    {
        $stores = Store::where('isActive', true)->get();
        $stores->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->name;
        });

        $billers = Waiter::where('isActive', true)->get();
        $billers->each(function ($query) {
            $query->value = $query->id;
            $query->label = trim(($query->code ? $query->code . ' - ' : '') . $query->firstName . ' ' . $query->lastName);
        });

        $customers = Customer::orderBy('customerName', 'asc')->get();
        $customers->each(function ($query) {
            $query->value = $query->id;
            $query->label = $query->customerName . ($query->phone ? ' (' . $query->phone . ')' : '');
        });

        return response()->json([
            'status' => 'success',
            'data' => [
                'stores' => $stores,
                'billers' => $billers,
                'customers' => $customers,
                'statusList' => [
                    ['value' => 'draft', 'label' => 'Draft'],
                    ['value' => 'pending', 'label' => 'Pending'],
                    ['value' => 'confirmed', 'label' => 'Confirmed'],
                    ['value' => 'completed', 'label' => 'Completed'],
                    ['value' => 'cancelled', 'label' => 'Cancelled'],
                    ['value' => 'returned', 'label' => 'Returned'],
                ],
                'paymentStatusList' => [
                    ['value' => 'unpaid', 'label' => 'Unpaid'],
                    ['value' => 'partial_paid', 'label' => 'Partial Paid'],
                    ['value' => 'paid', 'label' => 'Paid'],
                ],
            ],
        ], 200);
    }
}
