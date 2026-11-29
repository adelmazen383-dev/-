<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_provider_id')
                ->constrained('service_providers')
                ->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('customer_name', 180)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->string('location', 255)->nullable();
            $table->dateTime('appointment_at');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('upcoming'); // upcoming, completed, cancelled
            $table->timestamps();

            $table->index(['service_provider_id', 'status', 'appointment_at'], 'provider_appointments_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_appointments');
    }
};
