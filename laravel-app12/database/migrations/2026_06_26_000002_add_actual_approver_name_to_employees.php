<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (!Schema::hasColumn('employees', 'actual_approver_name')) {
                $table->string('actual_approver_name')->nullable()->after('manager_name');
            }
        });

        DB::table('employees')
            ->whereNull('actual_approver_name')
            ->update(['actual_approver_name' => DB::raw('manager_name')]);
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'actual_approver_name')) {
                $table->dropColumn('actual_approver_name');
            }
        });
    }
};
