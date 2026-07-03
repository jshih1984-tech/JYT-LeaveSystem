<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->string('display_unit')->default('hour');
            $table->string('request_unit')->default('hour');
            $table->unsignedTinyInteger('hours_per_day')->default(8);
            $table->decimal('min_request_hours', 8, 2)->default(1);
        });

        $rules = [
            'personal_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 0.5],
            'marriage_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8],
            'bereavement_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8],
            'maternity_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8],
            'prenatal_checkup_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1],
            'paternity_prenatal_checkup_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1],
            'menstrual_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8],
            'family_care_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1],
            'official_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 0.5],
            'annual_leave' => ['display_unit' => 'hour', 'request_unit' => 'both', 'min_request_hours' => 0.5],
        ];

        foreach ($rules as $code => $rule) {
            DB::table('leave_types')->where('code', $code)->update([
                'display_unit' => $rule['display_unit'],
                'request_unit' => $rule['request_unit'],
                'hours_per_day' => 8,
                'min_request_hours' => $rule['min_request_hours'],
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn(['display_unit', 'request_unit', 'hours_per_day', 'min_request_hours']);
        });
    }
};
