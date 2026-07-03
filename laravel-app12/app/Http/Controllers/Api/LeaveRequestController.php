<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\LeaveApprovalRequestedMail;
use App\Mail\LeaveRequestStatusChangedMail;
use App\Models\ApprovalLog;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestApproval;
use App\Models\LeaveRequestAttachment;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\MailNotification;
use App\Services\WorkdayCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LeaveRequestController extends Controller
{
    public function __construct(private readonly WorkdayCalendar $workdayCalendar)
    {
    }

    public function index(Request $request)
    {
        $query = LeaveRequest::with(['employee', 'leaveType', 'approver', 'approvals.approver', 'attachments'])->latest('submitted_at');
        $this->scopeVisibleRequests($query, $request);

        return response()->json(['requests' => $query->get()->map(fn ($leaveRequest) => $this->toPayload($leaveRequest))]);
    }

    private function scopeVisibleRequests($query, Request $request): void
    {
        $user = $request->user()->load('employee');
        if ($user->canAdmin()) {
            return;
        }

        if ($user->canApproveAcrossDepartments()) {
            $query->whereHas('approvals', fn ($approvalQuery) => $approvalQuery
                ->whereColumn('step_order', 'leave_requests.current_approval_step')
                ->where('approver_id', $user->employee_id)
                ->where('status', 'pending'));
            return;
        }

        if ($user->canApproveWithinDepartment()) {
            $query->whereHas('approvals', fn ($approvalQuery) => $approvalQuery
                ->whereColumn('step_order', 'leave_requests.current_approval_step')
                ->where('approver_id', $user->employee_id)
                ->where('status', 'pending'));
            return;
        }

        if (!$user->canManage()) {
            $query->where('employee_id', $request->user()->employee_id);
        }
    }

    public function store(Request $request)
    {
        $user = $request->user()->load('employee');
        $data = $request->validate([
            'type' => ['required', 'string', Rule::exists('leave_types', 'name')],
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'hours' => ['required', 'numeric', 'min:0.5'],
            'delegate' => ['required', 'string'],
            'reason' => ['required', 'string'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $leaveType = LeaveType::where('name', $data['type'])->firstOrFail();
        $data['hours'] = (float) $data['hours'];
        $employee = $user->employee;
        $approvalChain = $this->approvalChainFor($employee);
        $approver = $approvalChain[0]['approver'];
        abort_unless($this->isValidDelegate($employee, $data['delegate']), 422, '代理人需優先選同部門員工；同部門無其他員工時，才可選其他部門主管');
        $leaveYear = (int) Carbon::parse($data['start'])->format('Y');
        abort_if($leaveType->requires_attachment && !$request->hasFile('attachments'), 422, '此假別需上傳佐證文件');
        $this->validateMonthlyMenstrualLeave($employee, $leaveType, $data);
        $this->syncMissingBalance($employee, $leaveType, $leaveYear);
        $balance = EmployeeLeaveBalance::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('leave_year', $leaveYear)
            ->firstOrFail();
        abort_if($data['hours'] < $leaveType->min_request_hours, 422, "{$leaveType->name} 最小請假單位為 {$leaveType->min_request_hours} 小時");
        $this->validateRequestedHoursIncrement($leaveType, $data['hours']);
        abort_if(
            $leaveType->request_unit === 'day' && fmod($data['hours'], $leaveType->hours_per_day) !== 0.0,
            422,
            "{$leaveType->name} 必須以整天申請"
        );
        $this->validateRequestedHoursMatchDateRange($leaveType, $data);
        $pendingHours = LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->whereYear('start_date', $leaveYear)
            ->where('status', 'pending')
            ->sum('hours');
        $availableHours = max(0, $balance->remainingHours() - $pendingHours);
        if ($leaveType->code === 'menstrual_leave') {
            $availableHours = min($availableHours, $this->availableMonthlyMenstrualHours($employee, $leaveType, $data['start']));
        }
        abort_if($availableHours <= 0, 422, "{$leaveType->name} 目前沒有可申請額度");
        abort_if($data['hours'] > $availableHours, 422, "{$leaveType->name} 剩餘時數不足，目前可申請 {$availableHours} 小時");
        $this->validateNoConflictingOverlap($employee, $leaveType, $data);
        $hasPendingDuplicate = LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('start_date', $data['start'])
            ->where('end_date', $data['end'])
            ->where('status', 'pending')
            ->exists();
        abort_if($hasPendingDuplicate, 422, '已有相同日期與假別的待簽核申請，請勿重複送出');

        $leaveRequest = LeaveRequest::create([
            'request_no' => $this->nextRequestNo(),
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => $data['start'],
            'end_date' => $data['end'],
            'hours' => $data['hours'],
            'delegate' => $data['delegate'],
            'approver_id' => $approver->id,
            'reason' => $data['reason'],
            'status' => 'pending',
            'current_approval_step' => 1,
            'submitted_at' => now(),
        ]);

        foreach ($approvalChain as $approvalStep) {
            LeaveRequestApproval::create([
                'leave_request_id' => $leaveRequest->id,
                'step_order' => $approvalStep['step_order'],
                'approver_id' => $approvalStep['approver']->id,
                'approver_type' => $approvalStep['approver_type'],
                'status' => 'pending',
            ]);
        }

        ApprovalLog::create([
            'leave_request_id' => $leaveRequest->id,
            'actor_id' => $employee->id,
            'action' => 'submitted',
            'comment' => '建立請假申請',
        ]);

        $this->storeAttachments($request, $leaveRequest, $employee);

        $mailNotification = $this->notifyApprover($leaveRequest->load(['employee', 'leaveType', 'approver', 'approvals.approver', 'attachments']));
        $payload = $this->toPayload($leaveRequest);
        $payload['mailNotification'] = $mailNotification;

        return response()->json($payload, 201);
    }

    public function update(Request $request, LeaveRequest $leaveRequest)
    {
        abort_unless($request->user()->canManage(), 403, '沒有簽核權限');
        abort_unless($leaveRequest->status === 'pending', 422, '此申請單已完成簽核');
        $this->authorizeDecision($request, $leaveRequest);
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'comment' => ['nullable', 'string']]);
        $currentApproval = $this->currentApprovalFor($leaveRequest);

        if ($data['action'] === 'reject') {
            $currentApproval->update([
                'status' => 'rejected',
                'decided_at' => now(),
                'comment' => $data['comment'] ?? null,
            ]);
            $leaveRequest->update(['status' => 'rejected', 'decided_at' => now()]);
            $newStatus = 'rejected';
        } else {
            $currentApproval->update([
                'status' => 'approved',
                'decided_at' => now(),
                'comment' => $data['comment'] ?? null,
            ]);

            $nextApproval = $leaveRequest->approvals()
                ->where('step_order', '>', $currentApproval->step_order)
                ->orderBy('step_order')
                ->first();

            if ($nextApproval) {
                $leaveRequest->update([
                    'approver_id' => $nextApproval->approver_id,
                    'current_approval_step' => $nextApproval->step_order,
                ]);
                $newStatus = 'approved';
            } else {
                $this->finalizeApprovedRequest($leaveRequest);
                $newStatus = 'approved';
            }
        }

        ApprovalLog::create([
            'leave_request_id' => $leaveRequest->id,
            'actor_id' => $request->user()->employee_id,
            'action' => $newStatus,
            'comment' => $data['comment'] ?? null,
        ]);

        $freshLeaveRequest = $leaveRequest->fresh(['employee', 'leaveType', 'approver', 'approvals.approver', 'attachments']);
        $payload = $this->toPayload($freshLeaveRequest);
        $payload['mailNotification'] = $freshLeaveRequest->status === 'pending'
            ? $this->notifyApprover($freshLeaveRequest)
            : $this->notifyApplicant($freshLeaveRequest, $data['comment'] ?? null);

        return response()->json($payload);
    }

    private function authorizeDecision(Request $request, LeaveRequest $leaveRequest): void
    {
        $user = $request->user()->load('employee');
        if ($user->canAdmin()) {
            return;
        }

        $currentApproval = $this->currentApprovalFor($leaveRequest);
        if ($user->canApproveAcrossDepartments()) {
            abort_unless(
                $currentApproval->approver_id === $user->employee_id,
                403,
                '?芾蝪賣??銝?瘣曄策?芸楛?隢'
            );
            return;
        }

        $leaveRequest->loadMissing('employee');
        abort_unless(
            $user->canApproveWithinDepartment()
                && $currentApproval->approver_id === $user->employee_id,
            403,
            '只能簽核同部門且指派給自己的申請單'
        );
    }

    private function isApprovableEmployee(Employee $employee): bool
    {
        return User::where('employee_id', $employee->id)
            ->where('is_active', true)
            ->whereIn('role', User::APPROVER_ROLES)
            ->exists();
    }

    private function currentApprovalFor(LeaveRequest $leaveRequest): LeaveRequestApproval
    {
        return $leaveRequest->approvals()
            ->where('step_order', $leaveRequest->current_approval_step)
            ->where('status', 'pending')
            ->firstOrFail();
    }

    private function approvalChainFor(Employee $employee): array
    {
        $primaryApprover = $this->approverByName($employee->actual_approver_name ?: $employee->manager_name);
        abort_unless($primaryApprover, 422, '尚未設定第一簽核主管');
        abort_unless($this->isApprovableEmployee($primaryApprover), 422, '第一簽核主管必須是有效主管');
        abort_if($primaryApprover->id === $employee->id, 422, '第一簽核主管不可為申請人本人');

        $chain = [[
            'step_order' => 1,
            'approver' => $primaryApprover,
            'approver_type' => 'primary',
        ]];

        $secondaryApprover = $this->approverByName($employee->secondary_approver_name);
        if ($secondaryApprover && $secondaryApprover->id !== $primaryApprover->id) {
            abort_unless($this->isApprovableEmployee($secondaryApprover), 422, '第二簽核主管必須是有效主管');
            abort_if($secondaryApprover->id === $employee->id, 422, '第二簽核主管不可為申請人本人');
            $chain[] = [
                'step_order' => 2,
                'approver' => $secondaryApprover,
                'approver_type' => 'secondary',
            ];
        }

        return $chain;
    }

    private function approverByName(?string $name): ?Employee
    {
        if (!$name) {
            return null;
        }

        return Employee::where('name', $name)->first();
    }

    private function finalizeApprovedRequest(LeaveRequest $leaveRequest): void
    {
        $leaveYear = (int) Carbon::parse($leaveRequest->start_date)->format('Y');
        $balance = EmployeeLeaveBalance::where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('leave_year', $leaveYear)
            ->firstOrFail();

        abort_if($leaveRequest->hours > $balance->remainingHours(), 422, '假別餘額不足，無法核准');
        $balance->update(['used_hours' => (float) $balance->used_hours + (float) $leaveRequest->hours]);
        $leaveRequest->update(['status' => 'approved', 'current_approval_step' => null, 'decided_at' => now()]);
    }

    private function isValidDelegate(Employee $employee, string $delegateName): bool
    {
        $sameDepartmentDelegates = Employee::where('department', $employee->department)
            ->where('id', '<>', $employee->id)
            ->pluck('name');

        if ($sameDepartmentDelegates->isNotEmpty()) {
            return $sameDepartmentDelegates->contains($delegateName);
        }

        return Employee::where('name', $delegateName)
            ->where('department', '<>', $employee->department)
            ->whereHas('user', function ($query) {
                $query->where('is_active', true)
                    ->whereIn('role', User::APPROVER_ROLES);
            })
            ->exists();
    }

    public function downloadAttachment(Request $request, LeaveRequestAttachment $attachment)
    {
        $leaveRequest = $attachment->leaveRequest()->with('employee')->firstOrFail();
        abort_unless(
            $request->user()->canManage() || $leaveRequest->employee_id === $request->user()->employee_id,
            403,
            '沒有權限下載此附件'
        );

        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404, '附件不存在');

        return Storage::disk('local')->download($attachment->file_path, $attachment->file_name);
    }

    private function storeAttachments(Request $request, LeaveRequest $leaveRequest, Employee $employee): void
    {
        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('leave-attachments', 'local');
            LeaveRequestAttachment::create([
                'leave_request_id' => $leaveRequest->id,
                'uploaded_by' => $employee->id,
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
            ]);
        }
    }

    private function validateRequestedHoursMatchDateRange(LeaveType $leaveType, array $data): void
    {
        $rangeDays = $this->countWorkDays($data['start'], $data['end']);
        abort_if($rangeDays <= 0, 422, '此日期區間沒有可扣假工作日');
        $rangeHours = $rangeDays * $leaveType->hours_per_day;
        $rangeMinHours = (($rangeDays - 1) * $leaveType->hours_per_day) + $leaveType->min_request_hours;

        if ($leaveType->request_unit === 'day') {
            abort_if(
                (float) $data['hours'] !== (float) $rangeHours,
                422,
                "請假日期共 {$rangeDays} 天，{$leaveType->name} 必須申請 {$rangeDays} 天"
            );
            return;
        }

        abort_if(
            (float) $data['hours'] < $rangeMinHours || (float) $data['hours'] > $rangeHours,
            422,
            "請假區間需申請 {$rangeMinHours} 到 {$rangeHours} 小時"
        );
    }

    private function validateRequestedHoursIncrement(LeaveType $leaveType, float $requestedHours): void
    {
        $increment = (float) $leaveType->min_request_hours;
        if ($increment <= 0) {
            return;
        }

        $roundedToIncrement = round($requestedHours / $increment) * $increment;
        abort_if(
            abs($requestedHours - $roundedToIncrement) > 0.00001,
            422,
            "{$leaveType->name} 最小請假單位為 {$leaveType->min_request_hours} 小時"
        );
    }

    private function validateNoConflictingOverlap(Employee $employee, LeaveType $leaveType, array $data): void
    {
        $overlappingRequests = LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $data['end'])
            ->whereDate('end_date', '>=', $data['start'])
            ->get();

        if ($overlappingRequests->isEmpty()) {
            return;
        }

        $isSingleWorkDayRequest = $data['start'] === $data['end']
            && $this->countWorkDays($data['start'], $data['end']) === 1;

        abort_unless(
            $isSingleWorkDayRequest,
            422,
            '此日期區間已有待簽核或已核准請假，請勿重複申請'
        );

        $sameDayHours = (float) $data['hours'];

        foreach ($overlappingRequests as $request) {
            $isSameSingleDate = $request->start_date === $data['start']
                && $request->end_date === $data['start'];

            abort_unless(
                $isSameSingleDate,
                422,
                '此日期區間已有待簽核或已核准請假，請勿重複申請'
            );

            abort_if(
                (int) $request->leave_type_id === (int) $leaveType->id,
                422,
                '同一天已有相同假別的待簽核或已核准申請，請勿重複申請'
            );

            $sameDayHours += (float) $request->hours;
        }

        abort_if(
            $sameDayHours > ((float) $leaveType->hours_per_day + 0.00001),
            422,
            "同一天請假累計不可超過 {$leaveType->hours_per_day} 小時"
        );
    }

    private function countWorkDays(string $startDate, string $endDate): int
    {
        return $this->workdayCalendar->countWorkDays($startDate, $endDate);
    }

    private function nextRequestNo(): string
    {
        $prefix = 'LV-' . now()->format('Ym') . '-';
        $last = LeaveRequest::where('request_no', 'like', $prefix . '%')->latest('request_no')->first();
        $next = $last ? ((int) substr($last->request_no, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function validateMonthlyMenstrualLeave(Employee $employee, LeaveType $leaveType, array $data): void
    {
        if ($leaveType->code !== 'menstrual_leave') {
            return;
        }

        $start = Carbon::parse($data['start']);
        $end = Carbon::parse($data['end']);

        abort_if(!$start->isSameMonth($end), 422, '生理假不可跨月份申請');
        abort_if($data['hours'] > $leaveType->hours_per_day, 422, '生理假每月最多可申請 1 天');
        abort_if(
            $this->hasMonthlyMenstrualLeave($employee, $leaveType, $start),
            422,
            '本月已有待簽核或已核准的生理假，不能重複申請'
        );
    }

    private function availableMonthlyMenstrualHours(Employee $employee, LeaveType $leaveType, string $date): float
    {
        $month = Carbon::parse($date);
        $usedOrPendingHours = LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->whereDate('end_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->sum('hours');

        return max(0, $leaveType->hours_per_day - $usedOrPendingHours);
    }

    private function hasMonthlyMenstrualLeave(Employee $employee, LeaveType $leaveType, Carbon $month): bool
    {
        return LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->whereDate('end_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->exists();
    }

    private function syncMissingBalance(Employee $employee, LeaveType $leaveType, int $leaveYear): void
    {
        $hours = $leaveType->code === 'annual_leave'
            ? $employee->annualLeaveHoursForYear($leaveYear)
            : LeaveType::defaultHoursFor($employee->gender, $leaveType);

        EmployeeLeaveBalance::firstOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
            ['total_hours' => $hours, 'used_hours' => 0]
        );
    }

    private function notifyApprover(LeaveRequest $leaveRequest): array
    {
        $subject = "[請假簽核] {$leaveRequest->employee->name} 送出 {$leaveRequest->leaveType->name} 申請";
        try {
            Mail::to($leaveRequest->approver->email)->send(new LeaveApprovalRequestedMail($leaveRequest, $subject));
            MailNotification::create([
                'leave_request_id' => $leaveRequest->id,
                'recipient_name' => $leaveRequest->approver->name,
                'recipient_email' => $leaveRequest->approver->email,
                'subject' => $subject,
                'status' => 'sent',
            ]);
            return ['status' => 'sent', 'message' => "已寄送通知給 {$leaveRequest->approver->email}"];
        } catch (\Throwable $error) {
            MailNotification::create([
                'leave_request_id' => $leaveRequest->id,
                'recipient_name' => $leaveRequest->approver->name,
                'recipient_email' => $leaveRequest->approver->email,
                'subject' => $subject,
                'status' => 'failed',
                'error' => $error->getMessage(),
            ]);
            return ['status' => 'failed', 'message' => $error->getMessage()];
        }
    }

    private function notifyApplicant(LeaveRequest $leaveRequest, ?string $comment = null): array
    {
        if (!$leaveRequest->employee->email) {
            MailNotification::create([
                'leave_request_id' => $leaveRequest->id,
                'recipient_name' => $leaveRequest->employee->name,
                'recipient_email' => null,
                'subject' => '[請假簽核結果] 無法寄送：申請人沒有 Email',
                'status' => 'skipped',
                'error' => '申請人沒有 Email',
            ]);

            return ['status' => 'skipped', 'message' => '申請人沒有 Email'];
        }

        $statusText = $leaveRequest->status === 'approved' ? '已核准' : '已退回';
        $subject = "[請假簽核結果] {$leaveRequest->request_no} {$statusText}";

        try {
            Mail::to($leaveRequest->employee->email)->send(new LeaveRequestStatusChangedMail($leaveRequest, $subject, $comment));
            MailNotification::create([
                'leave_request_id' => $leaveRequest->id,
                'recipient_name' => $leaveRequest->employee->name,
                'recipient_email' => $leaveRequest->employee->email,
                'subject' => $subject,
                'status' => 'sent',
            ]);

            return ['status' => 'sent', 'message' => "已寄送通知給 {$leaveRequest->employee->email}"];
        } catch (\Throwable $error) {
            MailNotification::create([
                'leave_request_id' => $leaveRequest->id,
                'recipient_name' => $leaveRequest->employee->name,
                'recipient_email' => $leaveRequest->employee->email,
                'subject' => $subject,
                'status' => 'failed',
                'error' => $error->getMessage(),
            ]);

            return ['status' => 'failed', 'message' => $error->getMessage()];
        }
    }

    private function toPayload(LeaveRequest $leaveRequest): array
    {
        return [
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
        ];
    }
}
