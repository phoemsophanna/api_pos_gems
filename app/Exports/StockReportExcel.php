<?php

namespace App\Exports;

use Carbon\Carbon;
use App\Models\Warehouse;
use App\Models\InventoryTransaction;
use App\Models\StockTransfer;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Override;

class StockReportExcel implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    #[Override]
    public function collection()
    {
        $search = request('query');
        $warehouseId = request('warehouseId');
        $fromDate = request('fromDate');
        $toDate = request('toDate');

        $data = StockTransfer::query()

            // Search
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('transferRef', 'like', "%{$search}%");
                });
            })

            // Warehouse filter
            ->when($warehouseId, function ($q) use ($warehouseId) {
                $q->where(function ($query) use ($warehouseId) {
                    $query->where('fromWarehouseId', $warehouseId);
                });
            })

            // From date
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereDate('created_at', '>=', $fromDate);
            })

            // To date
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereDate('created_at', '<=', $toDate);
            })

            ->orderBy('id', 'desc')
            ->get();

        $data->each(function ($query) {
            $fromWarehouse = Warehouse::find($query->fromWarehouseId);
            $query->fromWarehouse = $fromWarehouse
                ? $fromWarehouse->name
                : 'Unknown';
            $toWarehouse = Warehouse::find($query->toWarehouseId);
            $query->toWarehouse = $toWarehouse
                ? $toWarehouse->name
                : 'Unknown';
            $query->date = Carbon::parse($query->created_at)
                ->format('D, d M Y H:i A');
        });

        return $data;
    }

    public function headings(): array
    {
        return [
            'From Warehouse',
            'To Warehouse',
            'Products',
            'Quantity Transfers',
            'Reference',
            'Transferred Date',
        ];
    }

    public function map($item): array
    {
        return [
            $item->fromWarehouse ?? 'Unknown',
            $item->toWarehouse ?? 'Unknown',
            $item->noProductTransfer,
            $item->qtyTransfer,
            $item->transferRef,
            $item->date,
        ];
    }
}
