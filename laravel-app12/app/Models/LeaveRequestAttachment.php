<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequestAttachment extends Model
{
    protected $fillable = [
        'leave_request_id',
        'uploaded_by',
        'file_name',
        'file_path',
        'mime_type',
        'file_size',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }
}
