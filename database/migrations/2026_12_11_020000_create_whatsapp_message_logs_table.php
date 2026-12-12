<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_message_logs')) {
            return;
        }

        Schema::create('whatsapp_message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_invoice_id')
                ->nullable()
                ->constrained('provider_invoices')
                ->nullOnDelete();
            $table->foreignId('service_provider_id')
                ->nullable()
                ->constrained('service_providers')
                ->nullOnDelete();
            $table->string('recipient_phone', 40)->index();
            $table->string('driver', 30)->index(); // sandbox, ultramsg, meta, webhook
            $table->string('purpose', 40)->default('attendance_code')->index(); // attendance_code, test
            $table->string('status', 30)->default('pending')->index(); // simulated, sent, failed
            $table->string('provider_message_id', 140)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('message_preview_enc')->nullable(); // Encrypted; populated only in sandbox/test for admin inspection
            $table->text('sandbox_code_enc')->nullable();    // Encrypted; populated only in sandbox mode for admin testing
            $table->text('error_message')->nullable();
            $table->string('triggered_by', 30)->default('system_auto'); // system_auto, admin_resend, admin_test
            $table->foreignId('sent_by_admin_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['provider_invoice_id', 'created_at'], 'wa_logs_inv_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_logs');
    }
};
