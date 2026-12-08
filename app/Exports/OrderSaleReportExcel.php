<?php

namespace App\Exports;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Waiter;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class OrderSaleReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = !empty($this->filters['query']) ? $this->filters['query'] : null;
        $storeId = !empty($this->filters['storeId']) ? $this->filters['storeId'] : null;
        $fromDate = !empty($this->filters['fromDate']) ? $this->filters['fromDate'] : null;
        $toDate = !empty($this->filters['toDate']) ? $this->filters['toDate'] : null;
        $status = !empty($this->filters['status']) ? $this->filters['status'] : null;
        $paymentStatus = !empty($this->filters['paymentStatus']) ? $this->filters['paymentStatus'] : null;
        $billerId = !empty($this->filters['billerId']) ? $this->filters['billerId'] : null;
        $customerId = !empty($this->filters['customerId']) ? $this->filters['customerId'] : null;

        $data = Order::query()
            ->when($storeId, fn($q) => $q->where('storeId', $storeId))
            ->when($billerId, fn($q) => $q->where('waiterId', $billerId))
            ->when($customerId, fn($q) => $q->where('customerId', $customerId))
            ->when($status, fn($q) => $q->where('status', $status))
            ->when($paymentStatus, fn($q) => $q->where('paymentStatus', $paymentStatus))
            ->when($fromDate && $toDate, function ($q) use ($fromDate, $toDate) {
                $q->whereBetween('created_at', [
                    Carbon::parse($fromDate)->startOfDay(),
                    Carbon::parse($toDate)->endOfDay(),
                ]);
            })
            ->when($search, function ($q) use ($search) {
                $q->where('orderNumber', 'LIKE', "%{$search}%");
            })
            ->orderByDesc('id')
            ->get();

        $count = 0;
        $data->each(function ($order) use (&$count) {
            $count++;
            $order->count = $count;
            $order->orderDate = Carbon::parse($order->created_at)->format('Y-m-d H:i A');
            $biller = Waiter::find($order->waiterId);
            $order->billerName = $biller
                ? trim(($biller->code ? $biller->code . ' - ' : '') . $biller->firstName . ' ' . $biller->lastName)
                : 'Unknown';
            $customer = Customer::find($order->customerId);
            $order->customerName = $customer ? $customer->customerName : 'Walk-in Customer';
            $order->discountAmount = $order->discountType === 'PERCENTAGE'
                ? ((float) $order->subtotal * ((float) $order->discount / 100.0))
                : (float) $order->discount;
            if ($order->paymentStatus === 'paid') {
                $order->remainDue = 0.0;
            } elseif ($order->paymentStatus === 'unpaid') {
                $order->remainDue = (float) (($order->remainDue ?? 0) > 0 ? $order->remainDue : $order->grandTotal);
            } else {
                $order->remainDue = (float) ($order->remainDue ?? 0);
            }
        });

        return $data;
    }

    public function headings(): array
    {
        return [
            'No',
            'Order Date',
            'Order Number',
            'Biller',
            'Customer',
            'Subtotal',
            'Discount',
            'Tax',
            'Grand Total',
            'Remain Due',
            'Status',
            'Payment Status',
        ];
    }

    public function map($item): array
    {
        return [
            $item->count,
            $item->orderDate,
            $item->orderNumber,
            $item->billerName,
            $item->customerName,
            round((float) ($item->subtotal ?? 0), 2),
            round((float) ($item->discountAmount ?? 0), 2),
            round((float) ($item->orderTaxAmount ?? 0), 2),
            round((float) ($item->grandTotal ?? 0), 2),
            round((float) ($item->remainDue ?? 0), 2),
            $item->status,
            $item->paymentStatus,
        ];
    }
}
