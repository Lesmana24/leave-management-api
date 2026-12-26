<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_user_id');
            $table->string('avatar_url', 2048)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['provider', 'provider_user_id'], 'uq_oauth_provider_user');
            $table->unique(['user_id', 'provider'], 'uq_oauth_user_provider');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE oauth_accounts ADD CONSTRAINT chk_oauth_provider CHECK (provider IN ('google', 'github'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_accounts');
    }
};
