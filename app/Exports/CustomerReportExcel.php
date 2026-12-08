<?php

namespace App\Exports;

use App\Models\Customer;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class CustomerReportExcel implements FromCollection, WithHeadings, WithMapping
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

        return Customer::query()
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

                        // Store filter
                        ->when(
                            $storeId !== null && $storeId !== '',
                            function ($q) use ($storeId) {
                                $q->where('storeId', $storeId);
                            }
                        )

                        // Order status filter
                        ->when(
                            $status !== null && $status !== '',
                            function ($q) use ($status) {
                                $q->where('status', $status);
                            }
                        )

                        // Date filter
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

            // Customer search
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
            ->get();
    }

    public function headings(): array
    {
        return [
            'Customer Name',
            'Phone Number',
            'Email',
            'Address',
            'Date of Birth',
            'Gender',

            'Total Orders',
            'Total Sales',
            'Total Due',
            'Total Discount',

            'Payment Count',
            'Total Paid',
            'Last Payment Date',
            'Payment Methods',
        ];
    }

    public function map($customer): array
    {
        $orders = $customer->orders;

        // Get all payment histories from customer's orders
        $payments = $orders->flatMap(function ($order) {
            return $order->paymentHistories;
        });

        // Get latest payment
        $lastPayment = $payments
            ->sortByDesc('created_at')
            ->first();

        // Get unique payment methods
        $paymentMethods = $payments
            ->pluck('paymentMethod')
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');

        return [
            // Customer information
            $customer->customerName ?? '',
            $customer->phone ?? '',
            $customer->email ?? '',
            $customer->address ?? '',
            $customer->dob ?? '',
            $customer->gender ?? '',

            // Order summary
            $orders->count(),
            $orders->sum('grandTotal'),
            $orders->sum('remainDue'),
            $orders->sum('discount'),

            // Payment history
            $payments->count(),
            $payments->sum('amount'),
            $lastPayment?->created_at
                ? Carbon::parse($lastPayment->created_at)->format('Y-m-d H:i:s')
                : '',
            $paymentMethods,
        ];
    }
}