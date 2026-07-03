<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('holidays', 'holiday_type')) {
            Schema::table('holidays', function (Blueprint $table) {
                $table->string('holiday_type')->default('solar')->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('holidays', 'holiday_type')) {
            Schema::table('holidays', function (Blueprint $table) {
                $table->dropColumn('holiday_type');
            });
        }
    }
};
