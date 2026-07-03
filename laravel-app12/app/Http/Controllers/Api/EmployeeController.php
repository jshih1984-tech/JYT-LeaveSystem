<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function summary(Request $request)
    {
        return response()->json(['employees' => $this->summaryRows($this->leaveYear($request))]);
    }

    public function updateSummary(Request $request, Employee $employee)
    {
        $this->authorizeAdmin($request);
        $leaveYear = $this->leaveYear($request);

        $data = $request->validate([
            'employee_name' => ['prohibited'],
            'employee_no' => ['prohibited'],
            'email' => ['prohibited'],
            'department' => ['prohibited'],
            'role' => ['prohibited'],
            'manager_name' => ['prohibited'],
            'actual_approver_name' => ['nullable', 'string', Rule::exists('employees', 'name')],
            'secondary_approver_name' => ['nullable', 'string', Rule::exists('employees', 'name')],
            'hire_date' => ['prohibited'],
            'gender' => ['prohibited'],
            'seniority_years' => ['prohibited'],
            'annual_leave_calculated_hours' => ['prohibited'],
            'sick_leave' => ['nullable', 'numeric', 'min:0'],
            'personal_leave' => ['nullable', 'numeric', 'min:0'],
            'marriage_leave' => ['nullable', 'numeric', 'min:0'],
            'bereavement_leave' => ['nullable', 'numeric', 'min:0'],
            'maternity_leave' => ['nullable', 'numeric', 'min:0'],
            'prenatal_checkup_leave' => ['nullable', 'numeric', 'min:0'],
            'paternity_prenatal_checkup_leave' => ['nullable', 'numeric', 'min:0'],
            'menstrual_leave' => ['nullable', 'numeric', 'min:0'],
            'family_care_leave' => ['nullable', 'numeric', 'min:0'],
            'official_leave' => ['nullable', 'numeric', 'min:0'],
            'annual_leave' => ['nullable', 'numeric', 'min:0'],
        ]);

        $approverUpdates = array_intersect_key($data, array_flip(['actual_approver_name', 'secondary_approver_name']));
        $this->validateApproverAssignments($employee, $approverUpdates);
        if ($approverUpdates) {
            $employee->update($approverUpdates);
        }

        $this->syncMissingBalances($employee, $leaveYear);
        foreach (LeaveType::all() as $leaveType) {
            if (!array_key_exists($leaveType->code, $data)) {
                continue;
            }

            $balance = EmployeeLeaveBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('leave_year', $leaveYear)
                ->firstOrFail();
            $remaining = $employee->gender === 'M' && in_array($leaveType->code, ['maternity_leave', 'menstrual_leave'], true)
                ? 0
                : (float) $data[$leaveType->code];

            if ($remaining > $balance->remainingHours()) {
                $balance->update(['total_hours' => (float) $balance->used_hours + $remaining]);
            }

            $balance->update(['used_hours' => (float) $balance->total_hours - $remaining]);
        }

        return response()->json(['employees' => $this->summaryRows($leaveYear)]);
    }

    public function summaryRows(?int $leaveYear = null)
    {
        $leaveYear ??= (int) now()->format('Y');

        return Employee::with(['balances' => fn ($query) => $query->where('leave_year', $leaveYear), 'balances.leaveType'])
            ->orderBy('employee_no')
            ->orderBy('id')
            ->get()
            ->map(function (Employee $employee) use ($leaveYear) {
            $this->syncAnnualLeaveBalance($employee, $leaveYear);
            $employee->load(['balances' => fn ($query) => $query->where('leave_year', $leaveYear), 'balances.leaveType']);

            $row = [
                'employee_no' => $employee->employee_no,
                'employee_name' => $employee->name,
                'email' => $employee->email,
                'department' => $employee->department,
                'role' => $employee->role,
                'manager_name' => $employee->manager_name,
                'actual_approver_name' => $employee->actual_approver_name,
                'secondary_approver_name' => $employee->secondary_approver_name,
                'hire_date' => $employee->hire_date?->toDateString(),
                'seniority_years' => $employee->calculatedSeniorityYears(),
                'gender' => $employee->gender,
                'leave_year' => $leaveYear,
                'annual_leave_calculated_hours' => $employee->calendarYearAnnualLeaveCalculatedHours($leaveYear),
                'annual_leave_carried_hours' => $employee->carriedAnnualLeaveHours($leaveYear),
            ];

            foreach ($employee->balances as $balance) {
                $row[$balance->leaveType->code] = round($balance->remainingHours(), 1);
            }

            return $row;
        })->values();
    }

    private function syncDefaultBalances(Employee $employee, ?int $leaveYear = null): void
    {
        $leaveYear ??= (int) now()->format('Y');

        foreach (LeaveType::where('is_active', true)->get() as $leaveType) {
            $hours = $leaveType->code === 'annual_leave'
                ? $employee->annualLeaveHoursForYear($leaveYear)
                : LeaveType::defaultHoursFor($employee->gender, $leaveType);
            EmployeeLeaveBalance::updateOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
                ['total_hours' => $hours]
            );
        }
    }

    private function syncMissingBalances(Employee $employee, ?int $leaveYear = null): void
    {
        $leaveYear ??= (int) now()->format('Y');

        foreach (LeaveType::where('is_active', true)->get() as $leaveType) {
            $hours = $leaveType->code === 'annual_leave'
                ? $employee->annualLeaveHoursForYear($leaveYear)
                : LeaveType::defaultHoursFor($employee->gender, $leaveType);
            EmployeeLeaveBalance::firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
                ['total_hours' => $hours, 'used_hours' => 0]
            );
        }
    }

    private function syncAnnualLeaveBalance(Employee $employee, ?int $leaveYear = null): void
    {
        $leaveYear ??= (int) now()->format('Y');
        $leaveType = LeaveType::where('code', 'annual_leave')->first();
        if (!$leaveType) {
            return;
        }

        EmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
            ['total_hours' => $employee->annualLeaveHoursForYear($leaveYear)]
        );
    }

    private function leaveYear(Request $request): int
    {
        return (int) ($request->integer('leave_year') ?: now()->format('Y'));
    }

    private function validateApproverAssignments(Employee $employee, array $approverUpdates): void
    {
        foreach ($approverUpdates as $field => $approverName) {
            if (!$approverName) {
                continue;
            }

            abort_if($approverName === $employee->name, 422, "{$field} 不可設定為員工本人");

            $isApprovable = User::whereHas('employee', fn ($query) => $query->where('name', $approverName))
                ->where('is_active', true)
                ->whereIn('role', User::APPROVER_ROLES)
                ->exists();

            abort_unless($isApprovable, 422, "{$field} 必須是有效簽核主管");
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->canAdmin(), 403, '沒有資料庫維護權限');
    }
}
