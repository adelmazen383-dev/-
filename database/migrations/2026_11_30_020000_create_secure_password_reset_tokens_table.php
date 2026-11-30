<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secure_password_reset_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('guard', 20); // 'web' or 'provider'
            $table->unsignedBigInteger('authenticatable_id');
            $table->char('email_hash', 64)->index();
            $table->char('token_hash', 64)->unique(); // SHA-256 of 256-bit raw CSPRNG token
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['guard', 'authenticatable_id', 'used_at'], 'sprt_guard_owner_used_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secure_password_reset_tokens');
    }
};
