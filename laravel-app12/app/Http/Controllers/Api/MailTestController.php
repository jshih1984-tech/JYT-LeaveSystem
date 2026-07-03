<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MailTestLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class MailTestController extends Controller
{
    public function store(Request $request)
    {
        abort_unless($request->user()->canAdmin(), 403, '只有管理員可以測試寄信');

        $data = $request->validate([
            'recipientEmail' => ['required', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $subject = $data['subject'] ?: '[線上簽核系統] SMTP 測試信';
        $message = $data['message'] ?: '這是一封 SMTP 測試信，不會建立請假單。';

        try {
            Mail::raw($message, function ($mail) use ($data, $subject) {
                $mail->to($data['recipientEmail'])->subject($subject);
            });

            $log = MailTestLog::create([
                'sent_by' => $request->user()->employee_id,
                'recipient_email' => $data['recipientEmail'],
                'subject' => $subject,
                'status' => 'sent',
            ]);
        } catch (\Throwable $error) {
            $log = MailTestLog::create([
                'sent_by' => $request->user()->employee_id,
                'recipient_email' => $data['recipientEmail'],
                'subject' => $subject,
                'status' => 'failed',
                'error' => $error->getMessage(),
            ]);
        }

        return response()->json([
            'id' => $log->id,
            'recipientEmail' => $log->recipient_email,
            'subject' => $log->subject,
            'status' => $log->status,
            'error' => $log->error,
            'createdAt' => $log->created_at?->format('Y-m-d H:i'),
        ], $log->status === 'sent' ? 200 : 422);
    }
}
