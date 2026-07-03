<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            if (!Schema::hasColumn('holidays', 'lunar_month')) {
                $table->unsignedTinyInteger('lunar_month')->nullable()->after('holiday_type');
            }
            if (!Schema::hasColumn('holidays', 'lunar_day')) {
                $table->unsignedTinyInteger('lunar_day')->nullable()->after('lunar_month');
            }
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            foreach (['lunar_day', 'lunar_month'] as $column) {
                if (Schema::hasColumn('holidays', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
