<?php

namespace App\Exports;

use App\Models\Waiter;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class CommissionReportExcel implements FromCollection, WithHeadings, WithMapping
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
        $fromDate = !empty($this->filters['fromDate']) ? $this->filters['fromDate'] : null;
        $toDate = !empty($this->filters['toDate']) ? $this->filters['toDate'] : null;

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
            ->get();

        return $data;
    }

    public function headings(): array
    {
        return ['Code', 'First Name', 'Last Name', 'Phone Number', 'Commission Amount'];
    }

    public function map($item): array
    {
        return [
            $item->code,
            $item->firstName,
            $item->lastName,
            $item->phone,
            $item->commission_total,
        ];
    }
}
