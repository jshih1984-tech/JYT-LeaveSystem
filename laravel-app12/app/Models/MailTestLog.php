<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailTestLog extends Model
{
    protected $fillable = [
        'sent_by',
        'recipient_email',
        'subject',
        'status',
        'error',
    ];
}
