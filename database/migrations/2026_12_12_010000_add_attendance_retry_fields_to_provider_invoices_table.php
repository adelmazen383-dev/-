<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provider_invoices')) {
            return;
        }

        Schema::table('provider_invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_retry_count')) {
                $table->unsignedTinyInteger('attendance_code_retry_count')
                    ->default(0)
                    ->after('attendance_code_message_id');
            }

            if (! Schema::hasColumn('provider_invoices', 'attendance_code_next_retry_at')) {
                $table->timestamp('attendance_code_next_retry_at')
                    ->nullable()
                    ->after('attendance_code_retry_count');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('provider_invoices')) {
            return;
        }

        Schema::table('provider_invoices', function (Blueprint $table) {
            $cols = [];
            foreach (['attendance_code_retry_count', 'attendance_code_next_retry_at'] as $col) {
                if (Schema::hasColumn('provider_invoices', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
