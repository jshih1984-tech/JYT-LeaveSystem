<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'hire_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->date('hire_date')->nullable()->after('manager_name');
            });
        }

        DB::table('employees')
            ->whereNull('hire_date')
            ->orderBy('id')
            ->get(['id', 'seniority_years'])
            ->each(function ($employee) {
                $years = max(0, (float) $employee->seniority_years);
                $hireDate = CarbonImmutable::now()
                    ->subDays((int) round($years * 365.2425))
                    ->toDateString();

                DB::table('employees')->where('id', $employee->id)->update([
                    'hire_date' => $hireDate,
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'hire_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('hire_date');
            });
        }
    }
};
