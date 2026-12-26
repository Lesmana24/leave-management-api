<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->smallInteger('quota_year');
            $table->date('start_date');
            $table->date('end_date');
            $table->smallInteger('total_days');
            $table->text('reason');
            $table->string('attachment_path');
            $table->string('attachment_original_name');
            $table->string('attachment_mime', 100);
            $table->unsignedInteger('attachment_size');
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status', 'start_date', 'end_date'], 'idx_leave_requests_overlap');
            $table->index(['status', 'created_at'], 'idx_leave_requests_admin_filter');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT chk_leave_requests_status CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT chk_leave_requests_dates CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT chk_leave_requests_total_days CHECK (total_days > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
