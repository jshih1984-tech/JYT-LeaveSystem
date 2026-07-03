<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    protected $fillable = [
        'employee_no',
        'name',
        'email',
        'department_id',
        'department',
        'job_title',
        'role',
        'manager_name',
        'actual_approver_name',
        'secondary_approver_name',
        'hire_date',
        'leave_date',
        'employment_status',
        'seniority_years',
        'gender',
    ];

    protected $casts = [
        'hire_date' => 'date',
        'leave_date' => 'date',
        'seniority_years' => 'float',
    ];

    public function departmentRecord()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function user()
    {
        return $this->hasOne(User::class);
    }

    public function balances()
    {
        return $this->hasMany(EmployeeLeaveBalance::class);
    }

    public function annualLeaveCalculatedHours(): int
    {
        $years = $this->calculatedSeniorityYears();

        return match (true) {
            $years < 0.5 => 0,
            $years < 1 => 24,
            $years < 2 => 56,
            $years < 3 => 80,
            $years < 5 => 112,
            $years < 10 => 120,
            default => min(240, (15 + (int) $years - 10) * 8),
        };
    }

    public function annualLeaveHoursForYear(?int $year = null): int
    {
        $year ??= (int) now()->format('Y');

        return $this->calendarYearAnnualLeaveCalculatedHours($year) + $this->carriedAnnualLeaveHours($year);
    }

    public function carriedAnnualLeaveHours(int $year): int
    {
        if (!$this->exists) {
            return 0;
        }

        return (int) AnnualLeaveSettlement::where('employee_id', $this->id)
            ->where('mode', 'carry')
            ->where('carried_to_year', $year)
            ->sum('carried_hours');
    }

    public function calendarYearAnnualLeaveCalculatedHours(?int $year = null): int
    {
        if (!$this->hire_date) {
            return $this->annualLeaveCalculatedHours();
        }

        $hireDate = $this->hire_date instanceof Carbon
            ? $this->hire_date->copy()->startOfDay()
            : Carbon::parse($this->hire_date)->startOfDay();
        $year ??= (int) now()->format('Y');
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEndExclusive = Carbon::create($year + 1, 1, 1)->startOfDay();

        if ($hireDate->gte($yearEndExclusive)) {
            return 0;
        }

        $hours = 0.0;

        foreach ($this->annualLeaveEntitlementPeriods($hireDate, $yearEndExclusive) as $period) {
            $periodStart = $period['start'];
            $periodEnd = $period['end'];
            if ($periodEnd->lte($yearStart) || $periodStart->gte($yearEndExclusive)) {
                continue;
            }

            $overlapStart = $periodStart->greaterThan($yearStart) ? $periodStart : $yearStart;
            $overlapEnd = $periodEnd->lessThan($yearEndExclusive) ? $periodEnd : $yearEndExclusive;
            $overlapDays = $overlapStart->diffInDays($overlapEnd);
            if ($overlapDays <= 0) {
                continue;
            }

            $hours += $period['hours'] * ($overlapDays / $period['base_days']);
        }

        return (int) round($hours);
    }

    private function annualLeaveEntitlementPeriods(Carbon $hireDate, Carbon $untilExclusive): array
    {
        $periods = [];

        $halfYearDate = $hireDate->copy()->addMonthsNoOverflow(6);
        $firstAnniversary = $hireDate->copy()->addYearNoOverflow();
        $periods[] = [
            'start' => $halfYearDate,
            'end' => $firstAnniversary,
            'hours' => 24,
            'base_days' => max(1, $halfYearDate->diffInDays($firstAnniversary)),
        ];

        for ($completedYears = 1; ; $completedYears++) {
            $start = $hireDate->copy()->addYearsNoOverflow($completedYears);
            if ($start->gte($untilExclusive)) {
                break;
            }

            $periods[] = [
                'start' => $start,
                'end' => $hireDate->copy()->addYearsNoOverflow($completedYears + 1),
                'hours' => $this->annualLeaveHoursForCompletedYears($completedYears),
                'base_days' => 365,
            ];
        }

        return $periods;
    }

    private function annualLeaveHoursForCompletedYears(int $years): int
    {
        return match (true) {
            $years < 1 => 0,
            $years < 2 => 56,
            $years < 3 => 80,
            $years < 5 => 112,
            $years < 10 => 120,
            default => min(240, (15 + $years - 10) * 8),
        };
    }

    public function calculatedSeniorityYears(): float
    {
        if (!$this->hire_date) {
            return (float) $this->seniority_years;
        }

        $hireDate = $this->hire_date instanceof Carbon
            ? $this->hire_date
            : Carbon::parse($this->hire_date);

        if ($hireDate->isFuture()) {
            return 0;
        }

        return round($hireDate->diffInDays(now()) / 365.2425, 2);
    }
}
