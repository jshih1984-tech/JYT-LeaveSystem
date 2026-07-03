<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeLeaveBalance extends Model
{
    protected $fillable = ['employee_id', 'leave_type_id', 'leave_year', 'total_hours', 'used_hours'];
    protected $casts = ['total_hours' => 'decimal:2', 'used_hours' => 'decimal:2'];

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function remainingHours(): float
    {
        return max(0, $this->total_hours - $this->used_hours);
    }
}
