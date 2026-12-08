<?php

namespace App\Http\Controllers\Report;

use App\Exports\SupplierReportExcel;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;

class SupplierReportController extends Controller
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

        $perPage = $request->input('per_page', 10);

        $suppliers = Supplier::query()
            ->with([
                'purchaseOrders' => function ($query) use (
                    $storeId,
                    $status,
                    $fromDate,
                    $toDate
                ) {
                    $query
                        ->when($storeId !== null, function ($q) use ($storeId) {
                            $q->where('storeId', $storeId);
                        })

                        ->when($status !== null && $status !== '', function ($q) use ($status) {
                            $q->where('status', $status);
                        })

                        ->when(
                            $fromDate !== null &&
                            $toDate !== null &&
                            $fromDate !== '' &&
                            $toDate !== '',
                            function ($q) use ($fromDate, $toDate) {
                                $q->whereBetween('orderDate', [
                                    Carbon::parse($fromDate)->startOfDay(),
                                    Carbon::parse($toDate)->endOfDay(),
                                ]);
                            }
                        );
                },
            ])

            ->when($query !== null && $query !== '', function ($q) use ($query) {
                $q->where(function ($search) use ($query) {
                    $search
                        ->where('code', 'like', "%{$query}%")
                        ->orWhere('name', 'like', "%{$query}%")
                        ->orWhere('contactPerson', 'like', "%{$query}%")
                        ->orWhere('phone', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%");
                });
            })

            ->orderBy('ordering')
            ->orderByDesc('id')
            ->paginate($perPage);

        $suppliers->through(function ($supplier) {

            $orders = $supplier->purchaseOrders;

            return [
                'id' => $supplier->id,

                // Supplier
                'code' => $supplier->code,
                'name' => $supplier->name,
                'contactPerson' => $supplier->contactPerson,
                'phone' => $supplier->phone,
                'phoneSecondary' => $supplier->phoneSecondary,
                'email' => $supplier->email,

                'address' => $supplier->address,
                'city' => $supplier->city,
                'country' => $supplier->country,

                'taxNumber' => $supplier->taxNumber,
                'leadTimeDays' => $supplier->leadTimeDays,
                'minimumOrderAmount' => $supplier->minimumOrderAmount,
                'currency' => $supplier->currency,

                'rating' => $supplier->rating,
                'isActive' => $supplier->isActive,

                // Purchase summary
                'purchaseCount' => $orders->count(),

                'totalQtyOrdered' => $orders->sum('totalQtyOrdered'),
                'totalQtyReceived' => $orders->sum('totalQtyReceived'),
                'totalQtyReturned' => $orders->sum('totalQtyReturned'),

                'totalAmount' => $orders->sum('totalAmount'),
                'totalTax' => $orders->sum('totalTax'),
                'totalDiscount' => $orders->sum('totalDiscount'),
                'shippingCost' => $orders->sum('shippingCost'),

                'grandTotal' => $orders->sum('grandTotal'),
                'payAmount' => $orders->sum('payAmount'),
            ];
        });

        return response()->json([
            'data' => $suppliers->items(),

            'pagination' => [
                'current_page' => $suppliers->currentPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
                'last_page' => $suppliers->lastPage(),
                'from' => $suppliers->firstItem(),
                'to' => $suppliers->lastItem(),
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
                new SupplierReportExcel($filters),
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
