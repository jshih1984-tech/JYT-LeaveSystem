<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'employee_no')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('employee_no')->nullable()->unique()->after('id');
            });
        }

        DB::table('employees')
            ->whereNull('employee_no')
            ->orderBy('id')
            ->get(['id'])
            ->each(function ($employee) {
                DB::table('employees')
                    ->where('id', $employee->id)
                    ->update(['employee_no' => 'EMP' . str_pad((string) $employee->id, 4, '0', STR_PAD_LEFT)]);
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'employee_no')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropUnique(['employee_no']);
                $table->dropColumn('employee_no');
            });
        }
    }
};
