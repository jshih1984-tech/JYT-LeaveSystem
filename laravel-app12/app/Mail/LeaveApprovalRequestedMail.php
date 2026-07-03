<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LeaveApprovalRequestedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public LeaveRequest $leaveRequest,
        public string $mailSubject,
    ) {
    }

    public function build()
    {
        return $this->subject($this->mailSubject)->text('emails.leave-approval-requested');
    }
}
