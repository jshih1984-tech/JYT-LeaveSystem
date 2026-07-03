{{ $leaveRequest->approver->name }} 您好：

{{ $leaveRequest->employee->name }} 已送出請假申請，請回到線上簽核系統處理。

申請單號：{{ $leaveRequest->request_no }}
申請人：{{ $leaveRequest->employee->name }}
部門：{{ $leaveRequest->employee->department }}
假別：{{ $leaveRequest->leaveType->name }}
日期：{{ $leaveRequest->start_date }} 至 {{ $leaveRequest->end_date }}
時數：{{ $leaveRequest->hours }} 小時
代理人：{{ $leaveRequest->delegate }}
事由：{{ $leaveRequest->reason }}
送出時間：{{ $leaveRequest->submitted_at?->format('Y-m-d H:i') }}

請回到線上簽核系統完成簽核。
