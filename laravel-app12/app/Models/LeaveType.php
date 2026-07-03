<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = [
        'name',
        'code',
        'default_hours',
        'display_unit',
        'request_unit',
        'hours_per_day',
        'min_request_hours',
        'requires_attachment',
        'is_active',
    ];
    protected $casts = [
        'default_hours' => 'decimal:2',
        'hours_per_day' => 'integer',
        'min_request_hours' => 'decimal:2',
        'requires_attachment' => 'boolean',
        'is_active' => 'boolean',
    ];

    public static function defaultHoursFor(string $gender, LeaveType $leaveType): float
    {
        if ($gender === 'M' && in_array($leaveType->code, ['maternity_leave', 'menstrual_leave'], true)) {
            return 0;
        }

        return $leaveType->default_hours;
    }
}
