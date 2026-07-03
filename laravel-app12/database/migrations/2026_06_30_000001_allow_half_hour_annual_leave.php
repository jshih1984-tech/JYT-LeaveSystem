<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE leave_types MODIFY default_hours DECIMAL(8, 2) NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE leave_types MODIFY min_request_hours DECIMAL(8, 2) NOT NULL DEFAULT 1');
            DB::statement('ALTER TABLE employee_leave_balances MODIFY total_hours DECIMAL(8, 2) NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE employee_leave_balances MODIFY used_hours DECIMAL(8, 2) NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE leave_requests MODIFY hours DECIMAL(8, 2) NOT NULL');
        }

        DB::table('leave_types')
            ->where('code', 'annual_leave')
            ->update(['min_request_hours' => 0.5]);
    }

    public function down(): void
    {
        DB::table('leave_types')
            ->where('code', 'annual_leave')
            ->update(['min_request_hours' => 1]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE leave_requests MODIFY hours INT UNSIGNED NOT NULL');
            DB::statement('ALTER TABLE employee_leave_balances MODIFY used_hours INT UNSIGNED NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE employee_leave_balances MODIFY total_hours INT UNSIGNED NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE leave_types MODIFY min_request_hours INT UNSIGNED NOT NULL DEFAULT 1');
            DB::statement('ALTER TABLE leave_types MODIFY default_hours INT UNSIGNED NOT NULL DEFAULT 0');
        }
    }
};
