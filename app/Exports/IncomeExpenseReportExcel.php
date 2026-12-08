<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IncomeExpenseReportExcel implements FromArray, ShouldAutoSize, WithStyles
{
    protected array $rows;
    protected array $summary;

    public function __construct(array $rows, array $summary)
    {
        $this->rows = $rows;
        $this->summary = $summary;
    }

    public function array(): array
    {
        $data = [
            ['Income & Expense Report', '', '', '', '', '', ''],
            ['Total Income', round((float) ($this->summary['totalIncome'] ?? 0), 2), '', '', '', '', ''],
            ['Total Expense', round((float) ($this->summary['totalExpense'] ?? 0), 2), '', '', '', '', ''],
            ['Profit & Loss', round((float) ($this->summary['netTotal'] ?? 0), 2), '', '', '', '', ''],
            ['', '', '', '', '', '', ''],
            ['No', 'Type', 'Source', 'Reference', 'Date', 'Store', 'Amount'],
        ];

        $count = 0;
        foreach ($this->rows as $row) {
            $count++;
            $data[] = [
                $count,
                $row->entryType ?? '',
                $row->source ?? '',
                $row->reference ?? '',
                !empty($row->date) ? Carbon::parse($row->date)->format('Y-m-d') : '',
                $row->store ?? '',
                round((float) ($row->amount ?? 0), 2),
            ];
        }

        return $data;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 13]],
            2 => ['font' => ['bold' => true]],
            3 => ['font' => ['bold' => true]],
            4 => ['font' => ['bold' => true]],
            6 => ['font' => ['bold' => true]],
        ];
    }
}
