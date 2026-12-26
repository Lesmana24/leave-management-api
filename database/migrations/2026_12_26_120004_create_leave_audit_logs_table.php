<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('leave_request_id')->constrained('leave_requests')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['leave_request_id', 'created_at'], 'idx_leave_audit_logs_request');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE leave_audit_logs ADD CONSTRAINT chk_audit_action CHECK (action IN ('created', 'approved', 'rejected'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_audit_logs');
    }
};
