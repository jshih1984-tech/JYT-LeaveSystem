{{ $leaveRequest->employee->name }} 您好：

您的請假申請已{{ $leaveRequest->status === 'approved' ? '核准' : '退回' }}。

申請單號：{{ $leaveRequest->request_no }}
假別：{{ $leaveRequest->leaveType->name }}
日期：{{ $leaveRequest->start_date }} 至 {{ $leaveRequest->end_date }}
時數：{{ $leaveRequest->hours }} 小時
代理人：{{ $leaveRequest->delegate }}
簽核人：{{ $leaveRequest->approver->name }}
簽核時間：{{ $leaveRequest->decided_at?->format('Y-m-d H:i') }}
@if($comment)
簽核備註：{{ $comment }}
@endif

請回到線上簽核系統查看詳細內容。
