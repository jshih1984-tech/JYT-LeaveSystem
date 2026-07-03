<?php

namespace Tests\Unit;

use App\Models\Employee;
use Tests\TestCase;

class EmployeeAnnualLeaveTest extends TestCase
{
    public function test_calendar_year_annual_leave_is_prorated_across_seniority_periods(): void
    {
        $employee = new Employee(['hire_date' => '2018-07-01']);

        $this->assertSame(52, $employee->calendarYearAnnualLeaveCalculatedHours(2019));
    }

    public function test_calendar_year_annual_leave_uses_multiple_periods_in_same_year(): void
    {
        $employee = new Employee(['hire_date' => '2018-08-01']);

        $this->assertSame(66, $employee->calendarYearAnnualLeaveCalculatedHours(2020));
    }

    public function test_calendar_year_annual_leave_caps_at_thirty_days(): void
    {
        $employee = new Employee(['hire_date' => '1990-01-01']);

        $this->assertSame(240, $employee->calendarYearAnnualLeaveCalculatedHours(2026));
    }
}
