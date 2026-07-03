<?php

use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\AnnualLeaveSettlement;
use App\Services\TaiwanHolidaySyncService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leave:reset-balances {--year= : Leave year to reset, defaults to the current year} {--dry-run : Preview changes without writing}', function () {
    $leaveYear = (int) ($this->option('year') ?: now()->format('Y'));
    $dryRun = (bool) $this->option('dry-run');
    $employees = Employee::orderBy('id')->get();
    $leaveTypes = LeaveType::where('is_active', true)->orderBy('id')->get();

    $this->info(($dryRun ? 'Previewing' : 'Resetting') . " leave balances for {$leaveYear}.");
    $this->table(['Employees', 'Leave types', 'Rows'], [[$employees->count(), $leaveTypes->count(), $employees->count() * $leaveTypes->count()]]);

    foreach ($employees as $employee) {
        foreach ($leaveTypes as $leaveType) {
            $totalHours = $leaveType->code === 'annual_leave'
                ? $employee->annualLeaveHoursForYear($leaveYear)
                : LeaveType::defaultHoursFor($employee->gender, $leaveType);

            if ($dryRun) {
                continue;
            }

            EmployeeLeaveBalance::updateOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
                ['total_hours' => $totalHours, 'used_hours' => 0]
            );
        }
    }

    $this->info($dryRun ? 'Dry run complete. No data was changed.' : 'Leave balances reset and recalculated.');
})->purpose('Reset used leave hours and recalculate yearly leave balances for every employee');

Artisan::command('leave:settle-annual {year : Leave year to settle} {mode : carry or payout} {--payout-hourly-rate= : Hourly payout rate used when mode is payout} {--dry-run : Preview changes without writing}', function () {
    $leaveYear = (int) $this->argument('year');
    $nextYear = $leaveYear + 1;
    $mode = (string) $this->argument('mode');
    $dryRun = (bool) $this->option('dry-run');
    $payoutHourlyRate = (float) ($this->option('payout-hourly-rate') ?: 0);

    if (!in_array($mode, ['carry', 'payout'], true)) {
        $this->error('Mode must be carry or payout.');
        return 1;
    }

    if ($mode === 'payout' && $payoutHourlyRate <= 0) {
        $this->error('Option --payout-hourly-rate is required when mode is payout.');
        return 1;
    }

    $annualLeaveType = LeaveType::where('code', 'annual_leave')->first();
    if (!$annualLeaveType) {
        $this->error('Cannot find annual leave type.');
        return 1;
    }

    $rows = [];
    $employees = Employee::orderBy('id')->get();

    foreach ($employees as $employee) {
        $balance = EmployeeLeaveBalance::firstOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $annualLeaveType->id, 'leave_year' => $leaveYear],
            ['total_hours' => $employee->annualLeaveHoursForYear($leaveYear), 'used_hours' => 0]
        );
        $remainingHours = $balance->remainingHours();
        $carriedHours = $mode === 'carry' ? $remainingHours : 0;
        $payoutHours = $mode === 'payout' ? $remainingHours : 0;
        $payoutAmount = $payoutHours * $payoutHourlyRate;

        $rows[] = [
            $employee->name,
            $balance->total_hours,
            $balance->used_hours,
            $remainingHours,
            $carriedHours,
            number_format($payoutAmount, 2, '.', ''),
        ];

        if ($dryRun) {
            continue;
        }

        AnnualLeaveSettlement::updateOrCreate(
            ['employee_id' => $employee->id, 'leave_year' => $leaveYear],
            [
                'mode' => $mode,
                'carried_to_year' => $mode === 'carry' ? $nextYear : null,
                'remaining_hours' => $remainingHours,
                'carried_hours' => $carriedHours,
                'payout_hours' => $payoutHours,
                'payout_hourly_rate' => $payoutHourlyRate,
                'payout_amount' => $payoutAmount,
                'settled_at' => now(),
            ]
        );

        if ($mode === 'carry') {
            EmployeeLeaveBalance::updateOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $annualLeaveType->id, 'leave_year' => $nextYear],
                ['total_hours' => $employee->annualLeaveHoursForYear($nextYear)]
            );
        } else {
            EmployeeLeaveBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $annualLeaveType->id)
                ->where('leave_year', $nextYear)
                ->update(['total_hours' => $employee->annualLeaveHoursForYear($nextYear)]);
        }
    }

    $this->table(['Employee', 'Total', 'Used', 'Remaining', 'Carry', 'Payout'], $rows);
    $this->info($dryRun ? 'Dry run complete. No data was changed.' : 'Annual leave settlement complete.');

    return 0;
})->purpose('Carry over or pay out unused annual leave at year end');

Artisan::command('holidays:sync-year {year? : Year to sync, defaults to next year} {--dry-run : Preview changes without writing}', function (TaiwanHolidaySyncService $holidaySync) {
    $year = (int) ($this->argument('year') ?: now()->addYear()->format('Y'));
    $dryRun = (bool) $this->option('dry-run');
    $rows = $holidaySync->syncYear($year, $dryRun);

    if (!$rows) {
        $this->warn("No holiday source rows are configured for {$year}.");
        return 1;
    }

    $this->table(
        ['Date', 'Name', 'Type', 'Lunar', 'Note'],
        collect($rows)->map(fn (array $row) => [
            $row['holiday_date'],
            $row['name'],
            $row['holiday_type'] === 'lunar' ? '農曆節慶' : '西元曆',
            isset($row['lunar_month'], $row['lunar_day']) ? "{$row['lunar_month']}/{$row['lunar_day']}" : '-',
            $row['note'],
        ])->all()
    );

    $this->info($dryRun ? "Dry run complete for {$year}. No data was changed." : "Taiwan holidays synced for {$year}.");

    return 0;
})->purpose('Sync Taiwan public holidays for a year');

Schedule::command('holidays:sync-year')
    ->yearlyOn(12, 1, '02:00')
    ->withoutOverlapping();
