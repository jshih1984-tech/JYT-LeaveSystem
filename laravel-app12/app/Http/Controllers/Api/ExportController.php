<?php

namespace App\Http\Controllers\Api;

use App\Exports\LeaveSummaryExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    public function leaveSummary(Request $request)
    {
        abort_unless($request->user()->canAdmin(), 403, '沒有匯出權限');

        $leaveYear = (int) ($request->integer('leave_year') ?: now()->format('Y'));

        return Excel::download(new LeaveSummaryExport($leaveYear), "leave-summary-{$leaveYear}.xlsx");
    }
}
