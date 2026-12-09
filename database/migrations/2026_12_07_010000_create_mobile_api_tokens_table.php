<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mobile_api_tokens')) {
            Schema::create('mobile_api_tokens', function (Blueprint $table) {
                $table->id();
                $table->string('guard', 20); // 'provider' | 'web'
                $table->unsignedBigInteger('authenticatable_id');
                $table->char('token_hash', 64)->unique(); // SHA-256 of 256-bit CSPRNG token
                $table->unsignedInteger('session_version_snapshot')->default(1);
                $table->string('device_name', 120)->nullable();
                $table->string('platform', 20)->nullable(); // 'ios' | 'android' | 'web'
                $table->string('ip_address', 45)->nullable();
                $table->dateTime('last_used_at')->nullable();
                $table->dateTime('expires_at')->index();
                $table->dateTime('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['guard', 'authenticatable_id', 'revoked_at'], 'mat_owner_revoked_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_api_tokens');
    }
};
