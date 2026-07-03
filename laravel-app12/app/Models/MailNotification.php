<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailNotification extends Model
{
    protected $fillable = [
        'leave_request_id',
        'recipient_name',
        'recipient_email',
        'subject',
        'status',
        'error',
    ];
}
