<?php

namespace App\Exports;

use App\Http\Controllers\Api\EmployeeController;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class LeaveSummaryExport implements FromArray, WithHeadings
{
    private array $rows;

    public function __construct(?int $leaveYear = null)
    {
        $this->rows = app(EmployeeController::class)->summaryRows($leaveYear)->toArray();
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return array_keys($this->rows[0] ?? [
            'employee_name' => null,
            'email' => null,
            'seniority_years' => null,
            'gender' => null,
            'annual_leave_calculated_hours' => null,
        ]);
    }
}
