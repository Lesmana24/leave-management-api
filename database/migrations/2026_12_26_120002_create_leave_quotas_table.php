<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_quotas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->smallInteger('year');
            $table->smallInteger('annual_limit')->default(12);
            $table->smallInteger('pending_days')->default(0);
            $table->smallInteger('used_days')->default(0);
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['user_id', 'year'], 'uq_leave_quotas_user_year');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE leave_quotas ADD CONSTRAINT chk_leave_quotas_limits CHECK (annual_limit > 0 AND used_days >= 0 AND pending_days >= 0 AND used_days + pending_days <= annual_limit)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_quotas');
    }
};
