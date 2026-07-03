<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalLog extends Model
{
    protected $fillable = ['leave_request_id', 'actor_id', 'action', 'comment'];
}
