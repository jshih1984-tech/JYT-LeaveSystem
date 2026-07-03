<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['holiday_date', 'name', 'holiday_type', 'lunar_month', 'lunar_day', 'is_active', 'note'];

    protected $casts = [
        'holiday_date' => 'date',
        'lunar_month' => 'integer',
        'lunar_day' => 'integer',
        'is_active' => 'boolean',
    ];
}
