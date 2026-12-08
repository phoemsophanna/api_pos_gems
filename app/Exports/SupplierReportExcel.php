<?php

namespace App\Exports;

use App\Models\Supplier;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class SupplierReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected array $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $query = $this->filters['query'] ?? null;
        $storeId = $this->filters['storeId'] ?? null;
        $status = $this->filters['status'] ?? null;
        $fromDate = $this->filters['fromDate'] ?? null;
        $toDate = $this->filters['toDate'] ?? null;

        return Supplier::query()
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
                                $q->whereBetween('orderDate', [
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
                            ->where('code', 'like', "%{$query}%")
                            ->orWhere('name', 'like', "%{$query}%")
                            ->orWhere(
                                'contactPerson',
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

            ->orderBy('ordering')
            ->orderByDesc('id')
            ->get();
    }

    public function headings(): array
    {
        return [
            'Supplier Name',
            'Phone Number',
            'Total Orders',
            'Total Amount',
            'Total Purchase',
            'Total Return',
        ];
    }

    public function map($supplier): array
    {
        $orders = $supplier->purchaseOrders;

        return [
            $supplier->name ?? '',
            $supplier->phone ?? '',

            // Total quantity ordered
            $orders->sum('totalQtyOrdered'),

            // Total purchase amount
            $orders->sum('grandTotal'),

            // Number of purchase orders
            $orders->count(),

            // Total quantity returned
            $orders->sum('totalQtyReturned'),
        ];
    }
}