<?php

namespace App\Http\Controllers\Report;

use App\Exports\CustomerReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class CustomerReportController extends Controller
{
    protected $excel;

    public function __construct(ExcelWriter $excel)
    {
        $this->excel = $excel;
    }

    public function index(Request $request)
    {
        $query = $request->input('query');
        $storeId = $request->input('storeId');
        $status = $request->input('status');
        $fromDate = $request->input('fromDate');
        $toDate = $request->input('toDate');

        $customers = Customer::query()
            ->with([
                'orders' => function ($order) use (
                    $storeId,
                    $status,
                    $fromDate,
                    $toDate
                ) {
                    $order
                        ->with([
                            'paymentHistories'
                        ])

                        ->when($storeId !== null, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })

                        ->when(
                            $status !== null && $status !== '',
                            function ($q) use ($status) {
                                $q->where('status', $status);
                            }
                        )

                        ->when(
                            $fromDate !== null &&
                            $toDate !== null &&
                            $fromDate !== '' &&
                            $toDate !== '',
                            function ($q) use ($fromDate, $toDate) {
                                $q->whereBetween('created_at', [
                                    Carbon::parse($fromDate)->startOfDay(),
                                    Carbon::parse($toDate)->endOfDay(),
                                ]);
                            }
                        );
                },
            ])

            ->when(
                $query !== null && $query !== '',
                function ($q) use ($query) {
                    $q->where(function ($search) use ($query) {
                        $search
                            ->where(
                                'customerName',
                                'like',
                                "%{$query}%"
                            )
                            ->orWhere(
                                'phone',
                                'like',
                                "%{$query}%"
                            )
                            ->orWhere(
                                'email',
                                'like',
                                "%{$query}%"
                            );
                    });
                }
            )

            ->orderByDesc('id')
            ->paginate(
                $request->input('per_page', 10)
            );

        $customers->through(function ($customer) {

            $orders = $customer->orders;

            // All payment histories from customer's orders
            $payments = $orders->flatMap(function ($order) {
                return $order->paymentHistories;
            });

            return [
                'id' => $customer->id,

                // Customer information
                'customerName' => $customer->customerName,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'dob' => $customer->dob,
                'gender' => $customer->gender,

                // Order summary
                'totalOrders' => $orders->count(),

                'totalSales' => $orders->sum('grandTotal'),

                'totalDue' => $orders->sum('remainDue'),

                'totalDiscount' => $orders->sum('discount'),

                // Payment history summary
                'paymentCount' => $payments->count(),

                'totalPaid' => $payments->sum('amount'),

                'lastPaymentDate' => $payments
                    ->sortByDesc('created_at')
                    ->first()?->created_at,

                'paymentMethods' => $payments
                    ->pluck('paymentMethod')
                    ->filter()
                    ->unique()
                    ->values()
                    ->implode(', '),
            ];
        });

        return response()->json([
            'data' => $customers->items(),

            'pagination' => [
                'current_page' => $customers->currentPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'last_page' => $customers->lastPage(),
                'from' => $customers->firstItem(),
                'to' => $customers->lastItem(),
            ],
        ], 200);
    }

    public function exportReport(Request $request)
    {
        try {
            $filters = $request->only([
                "query",
                "storeId",
                "fromDate",
                "toDate",
                "status"
            ]);

            return $this->excel->download(
                new CustomerReportExcel($filters),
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
