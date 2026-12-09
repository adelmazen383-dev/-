<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mobile_device_tokens')) {
            Schema::create('mobile_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->string('guard', 20); // 'provider' | 'web'
                $table->unsignedBigInteger('authenticatable_id');
                $table->string('token', 255)->unique();
                $table->string('platform', 20)->default('android'); // 'ios' | 'android'
                $table->string('device_name', 120)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                $table->index(['guard', 'authenticatable_id', 'is_active'], 'mdt_owner_active_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_device_tokens');
    }
};
