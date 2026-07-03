<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employee_leave_balances', 'leave_year')) {
            Schema::table('employee_leave_balances', function (Blueprint $table) {
                $table->unsignedSmallInteger('leave_year')->default((int) date('Y'))->after('leave_type_id');
            });
        }

        Schema::table('employee_leave_balances', function (Blueprint $table) {
            $table->index('employee_id', 'employee_leave_balances_employee_id_index');
            $table->index('leave_type_id', 'employee_leave_balances_leave_type_id_index');
            $table->dropUnique(['employee_id', 'leave_type_id']);
            $table->unique(['employee_id', 'leave_type_id', 'leave_year'], 'employee_leave_balances_employee_type_year_unique');
        });
    }

    public function down(): void
    {
        $currentYear = (int) date('Y');

        DB::table('employee_leave_balances')
            ->where('leave_year', '<>', $currentYear)
            ->delete();

        Schema::table('employee_leave_balances', function (Blueprint $table) {
            $table->dropUnique('employee_leave_balances_employee_type_year_unique');
            $table->unique(['employee_id', 'leave_type_id']);
            $table->dropIndex('employee_leave_balances_employee_id_index');
            $table->dropIndex('employee_leave_balances_leave_type_id_index');
            $table->dropColumn('leave_year');
        });
    }
};
