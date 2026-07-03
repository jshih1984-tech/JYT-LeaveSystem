<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_leave_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('leave_year');
            $table->string('mode');
            $table->unsignedSmallInteger('carried_to_year')->nullable();
            $table->unsignedInteger('remaining_hours')->default(0);
            $table->unsignedInteger('carried_hours')->default(0);
            $table->unsignedInteger('payout_hours')->default(0);
            $table->decimal('payout_hourly_rate', 10, 2)->default(0);
            $table->decimal('payout_amount', 12, 2)->default(0);
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'leave_year']);
            $table->index(['carried_to_year', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_leave_settlements');
    }
};
