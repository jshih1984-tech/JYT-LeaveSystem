<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\HolidayController;
use App\Http\Controllers\Api\LeaveRequestController;
use App\Http\Controllers\Api\MailTestController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/dashboard/monthly-leave-stats', [DashboardController::class, 'monthlyLeaveStats']);
    Route::get('/holidays', [HolidayController::class, 'index']);
    Route::post('/holidays', [HolidayController::class, 'store']);
    Route::patch('/holidays/{holiday}', [HolidayController::class, 'update']);
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy']);
    Route::post('/mail-tests', [MailTestController::class, 'store']);

    Route::get('/employees/leave-summary', [EmployeeController::class, 'summary']);
    Route::patch('/employees/{employee:name}/leave-summary', [EmployeeController::class, 'updateSummary']);

    Route::get('/leave-requests', [LeaveRequestController::class, 'index']);
    Route::post('/leave-requests', [LeaveRequestController::class, 'store']);
    Route::patch('/leave-requests/{leaveRequest:request_no}', [LeaveRequestController::class, 'update']);
    Route::get('/leave-request-attachments/{attachment}', [LeaveRequestController::class, 'downloadAttachment']);

    Route::get('/exports/leave-summary.xlsx', [ExportController::class, 'leaveSummary']);
});
