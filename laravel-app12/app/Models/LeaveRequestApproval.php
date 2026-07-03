<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequestApproval extends Model
{
    protected $fillable = [
        'leave_request_id',
        'step_order',
        'approver_id',
        'approver_type',
        'status',
        'decided_at',
        'comment',
    ];

    protected $casts = ['decided_at' => 'datetime'];

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approver_id');
    }
}
