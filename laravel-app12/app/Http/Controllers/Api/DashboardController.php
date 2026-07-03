<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const MONTH_LABELS = [
        1 => '1月',
        2 => '2月',
        3 => '3月',
        4 => '4月',
        5 => '5月',
        6 => '6月',
        7 => '7月',
        8 => '8月',
        9 => '9月',
        10 => '10月',
        11 => '11月',
        12 => '12月',
    ];

    public function index(Request $request)
    {
        $leaveYear = (int) now()->format('Y');
        $user = $request->user()->load('employee');
        $this->syncMissingBalances($user->employee, $leaveYear);
        $user->load(['employee.balances' => fn ($query) => $query->where('leave_year', $leaveYear), 'employee.balances.leaveType']);
        $query = LeaveRequest::with(['employee', 'leaveType', 'approver', 'approvals.approver', 'attachments'])->latest('submitted_at');

        if ($user->canAdmin()) {
            // Admin can review all requests.
        } elseif ($user->canApproveAcrossDepartments()) {
            $query->whereHas('approvals', fn ($approvalQuery) => $approvalQuery
                ->whereColumn('step_order', 'leave_requests.current_approval_step')
                ->where('approver_id', $user->employee_id)
                ->where('status', 'pending'));
        } elseif ($user->canApproveWithinDepartment()) {
            $query->whereHas('approvals', fn ($approvalQuery) => $approvalQuery
                ->whereColumn('step_order', 'leave_requests.current_approval_step')
                ->where('approver_id', $user->employee_id)
                ->where('status', 'pending'));
        } else {
            $query->where('employee_id', $user->employee_id);
        }

        return response()->json([
            'leaveBalances' => $user->employee->balances->map(function ($balance) use ($user) {
                $pendingHours = LeaveRequest::where('employee_id', $user->employee_id)
                    ->where('leave_type_id', $balance->leave_type_id)
                    ->whereYear('start_date', $balance->leave_year)
                    ->where('status', 'pending')
                    ->sum('hours');
                $totalHours = (float) $balance->total_hours;
                $usedHours = (float) $balance->used_hours;

                if ($balance->leaveType->code === 'menstrual_leave') {
                    $month = Carbon::now();
                    $usedHours = $this->monthlyMenstrualHours($user->employee_id, $balance->leave_type_id, 'approved', $month);
                    $pendingHours = $this->monthlyMenstrualHours($user->employee_id, $balance->leave_type_id, 'pending', $month);
                    $totalHours = (float) $balance->total_hours > 0 ? (float) $balance->leaveType->hours_per_day : 0;
                    $usedHours = min($usedHours, $totalHours);
                    $pendingHours = min($pendingHours, max(0, $totalHours - $usedHours));
                }

                return [
                    'code' => $balance->leaveType->code,
                    'type' => $balance->leaveType->name,
                    'total' => round($totalHours, 1),
                    'used' => round($usedHours, 1),
                    'pending' => round($pendingHours, 1),
                    'available' => round(max(0, $totalHours - $usedHours - $pendingHours), 1),
                    'displayUnit' => $balance->leaveType->display_unit,
                    'requestUnit' => $balance->leaveType->request_unit,
                    'hoursPerDay' => $balance->leaveType->hours_per_day,
                    'minRequestHours' => (float) $balance->leaveType->min_request_hours,
                    'requiresAttachment' => $balance->leaveType->requires_attachment,
                ];
            })->values(),
            'requests' => $query->get()->map(fn ($leaveRequest) => [
                'id' => $leaveRequest->request_no,
                'employee' => $leaveRequest->employee->name,
                'department' => $leaveRequest->employee->department,
                'type' => $leaveRequest->leaveType->name,
                'start' => $leaveRequest->start_date,
                'end' => $leaveRequest->end_date,
                'hours' => (float) $leaveRequest->hours,
                'delegate' => $leaveRequest->delegate,
                'approver' => $leaveRequest->approver->name,
                'currentApprovalStep' => $leaveRequest->current_approval_step,
                'approvalPath' => $leaveRequest->approvals
                    ->map(fn ($approval) => $approval->approver->name)
                    ->values(),
                'approvals' => $leaveRequest->approvals->map(fn ($approval) => [
                    'step' => $approval->step_order,
                    'approver' => $approval->approver->name,
                    'type' => $approval->approver_type,
                    'status' => $approval->status,
                    'decidedAt' => $approval->decided_at?->format('Y-m-d H:i'),
                ])->values(),
                'reason' => $leaveRequest->reason,
                'status' => ['pending' => '待簽核', 'approved' => '已核准', 'rejected' => '已退回'][$leaveRequest->status],
                'submittedAt' => $leaveRequest->submitted_at?->format('Y-m-d H:i'),
                'attachments' => $leaveRequest->attachments->map(fn ($attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->file_name,
                    'mimeType' => $attachment->mime_type,
                    'size' => $attachment->file_size,
                    'url' => "/leave-request-attachments/{$attachment->id}",
                ])->values(),
            ])->values(),
        ]);
    }

    public function monthlyLeaveStats(Request $request)
    {
        $year = (int) $request->query('year', now()->format('Y'));
        $year = max(2000, min(2100, $year));
        $user = $request->user()->load('employee');
        $query = LeaveRequest::with(['employee', 'leaveType'])
            ->whereYear('start_date', $year);

        if ($user->canAdmin() || $user->canApproveAcrossDepartments()) {
            // Senior approvers can review company-wide trends.
        } elseif ($user->canApproveWithinDepartment()) {
            $query->whereHas('employee', fn ($employeeQuery) => $employeeQuery
                ->where('department', $user->employee->department));
        } else {
            $query->where('employee_id', $user->employee_id);
        }

        $months = collect(range(1, 12))->mapWithKeys(fn ($month) => [$month => [
            'month' => $month,
            'label' => self::MONTH_LABELS[$month],
            'approvedHours' => 0.0,
            'pendingHours' => 0.0,
            'rejectedHours' => 0.0,
            'requestCount' => 0,
            'approvedCount' => 0,
            'pendingCount' => 0,
            'rejectedCount' => 0,
        ]])->all();
        $leaveTypes = [];

        foreach ($query->get() as $leaveRequest) {
            $month = Carbon::parse($leaveRequest->start_date)->month;
            $status = $leaveRequest->status;
            $hours = (float) $leaveRequest->hours;
            $months[$month]['requestCount']++;
            $months[$month]["{$status}Hours"] += $hours;
            $months[$month]["{$status}Count"]++;

            $type = $leaveRequest->leaveType->name;
            $leaveTypes[$type] ??= [
                'type' => $type,
                'approvedHours' => 0.0,
                'pendingHours' => 0.0,
                'rejectedHours' => 0.0,
                'requestCount' => 0,
            ];
            $leaveTypes[$type]['requestCount']++;
            $leaveTypes[$type]["{$status}Hours"] += $hours;
        }

        $months = collect($months)->map(fn ($month) => [
            ...$month,
            'approvedHours' => round($month['approvedHours'], 1),
            'pendingHours' => round($month['pendingHours'], 1),
            'rejectedHours' => round($month['rejectedHours'], 1),
        ])->values();

        return response()->json([
            'year' => $year,
            'months' => $months,
            'leaveTypes' => collect($leaveTypes)
                ->map(fn ($type) => [
                    ...$type,
                    'approvedHours' => round($type['approvedHours'], 1),
                    'pendingHours' => round($type['pendingHours'], 1),
                    'rejectedHours' => round($type['rejectedHours'], 1),
                ])
                ->sortByDesc('approvedHours')
                ->values(),
        ]);
    }

    private function monthlyMenstrualHours(int $employeeId, int $leaveTypeId, string $status, Carbon $month): float
    {
        return LeaveRequest::where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->where('status', $status)
            ->whereDate('start_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->whereDate('end_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->sum('hours');
    }

    private function syncMissingBalances(Employee $employee, int $leaveYear): void
    {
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
}
