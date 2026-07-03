<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $codes = ['personal_leave', 'sick_leave', 'official_leave', 'annual_leave'];

    public function up(): void
    {
        DB::table('leave_types')
            ->whereIn('code', $this->codes)
            ->update(['min_request_hours' => 0.5]);
    }

    public function down(): void
    {
        DB::table('leave_types')
            ->whereIn('code', $this->codes)
            ->update(['min_request_hours' => 1]);
    }
};
