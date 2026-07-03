<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualLeaveSettlement extends Model
{
    protected $fillable = [
        'employee_id',
        'leave_year',
        'mode',
        'carried_to_year',
        'remaining_hours',
        'carried_hours',
        'payout_hours',
        'payout_hourly_rate',
        'payout_amount',
        'settled_at',
    ];

    protected $casts = [
        'leave_year' => 'integer',
        'carried_to_year' => 'integer',
        'remaining_hours' => 'integer',
        'carried_hours' => 'integer',
        'payout_hours' => 'integer',
        'payout_hourly_rate' => 'decimal:2',
        'payout_amount' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
