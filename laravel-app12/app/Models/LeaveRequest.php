<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    protected $fillable = [
        'request_no',
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'hours',
        'delegate',
        'approver_id',
        'reason',
        'status',
        'current_approval_step',
        'submitted_at',
        'decided_at',
    ];

    protected $casts = ['hours' => 'decimal:2', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approver_id');
    }

    public function approvals()
    {
        return $this->hasMany(LeaveRequestApproval::class)->orderBy('step_order');
    }

    public function currentApproval()
    {
        return $this->hasOne(LeaveRequestApproval::class)
            ->whereColumn('step_order', 'leave_requests.current_approval_step');
    }

    public function attachments()
    {
        return $this->hasMany(LeaveRequestAttachment::class);
    }
}
