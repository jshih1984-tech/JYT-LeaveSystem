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
            if (!Schema::hasColumn('employees', 'secondary_approver_name')) {
                $table->string('secondary_approver_name')->nullable()->after('actual_approver_name');
            }
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('leave_requests', 'current_approval_step')) {
                $table->unsignedTinyInteger('current_approval_step')->nullable()->after('status');
            }
        });

        Schema::create('leave_request_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order');
            $table->foreignId('approver_id')->constrained('employees');
            $table->string('approver_type')->default('primary');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['leave_request_id', 'step_order']);
        });

        DB::table('leave_requests')
            ->whereNotNull('approver_id')
            ->orderBy('id')
            ->get()
            ->each(function ($leaveRequest) {
                DB::table('leave_request_approvals')->insert([
                    'leave_request_id' => $leaveRequest->id,
                    'step_order' => 1,
                    'approver_id' => $leaveRequest->approver_id,
                    'approver_type' => 'primary',
                    'status' => $leaveRequest->status === 'pending' ? 'pending' : $leaveRequest->status,
                    'decided_at' => $leaveRequest->decided_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        DB::table('leave_requests')
            ->where('status', 'pending')
            ->whereNull('current_approval_step')
            ->update(['current_approval_step' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_approvals');

        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'current_approval_step')) {
                $table->dropColumn('current_approval_step');
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'secondary_approver_name')) {
                $table->dropColumn('secondary_approver_name');
            }
        });
    }
};
