<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('leave_types')->updateOrInsert(
            ['code' => 'sick_leave'],
            [
                'name' => '病假',
                'default_hours' => 0,
                'display_unit' => 'hour',
                'request_unit' => 'hour',
                'hours_per_day' => 8,
                'min_request_hours' => 0.5,
                'requires_attachment' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $leaveTypeId = DB::table('leave_types')->where('code', 'sick_leave')->value('id');
        DB::table('employees')->select('id')->orderBy('id')->get()->each(function ($employee) use ($leaveTypeId) {
            DB::table('employee_leave_balances')->updateOrInsert(
                ['employee_id' => $employee->id, 'leave_type_id' => $leaveTypeId],
                ['total_hours' => 0, 'used_hours' => 0, 'created_at' => now(), 'updated_at' => now()]
            );
        });
    }

    public function down(): void
    {
        $leaveTypeId = DB::table('leave_types')->where('code', 'sick_leave')->value('id');
        if ($leaveTypeId) {
            DB::table('employee_leave_balances')->where('leave_type_id', $leaveTypeId)->delete();
            DB::table('leave_types')->where('id', $leaveTypeId)->delete();
        }
    }
};
