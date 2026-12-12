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
            if (! Schema::hasColumn('provider_invoices', 'attendance_verification_required')) {
                $table->boolean('attendance_verification_required')
                    ->default(false)
                    ->after('wallet_credited_at')
                    ->index('pi_att_req_idx');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_hash')) {
                $table->string('attendance_code_hash', 128)
                    ->nullable()
                    ->after('attendance_verification_required');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_sent_at')) {
                $table->timestamp('attendance_code_sent_at')
                    ->nullable()
                    ->after('attendance_code_hash');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_channel')) {
                $table->string('attendance_code_channel', 40)
                    ->nullable()
                    ->after('attendance_code_sent_at');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_delivery_status')) {
                $table->string('attendance_code_delivery_status', 30)
                    ->nullable()
                    ->after('attendance_code_channel')
                    ->index('pi_att_deliv_idx');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_delivery_error')) {
                $table->text('attendance_code_delivery_error')
                    ->nullable()
                    ->after('attendance_code_delivery_status');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_message_id')) {
                $table->string('attendance_code_message_id', 140)
                    ->nullable()
                    ->after('attendance_code_delivery_error');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_attempts')) {
                $table->unsignedSmallInteger('attendance_code_attempts')
                    ->default(0)
                    ->after('attendance_code_message_id');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_code_locked_until')) {
                $table->timestamp('attendance_code_locked_until')
                    ->nullable()
                    ->after('attendance_code_attempts');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_verified_at')) {
                $table->timestamp('attendance_verified_at')
                    ->nullable()
                    ->after('attendance_code_locked_until')
                    ->index('pi_att_verified_idx');
            }
            if (! Schema::hasColumn('provider_invoices', 'attendance_verified_by_admin_id')) {
                $table->foreignId('attendance_verified_by_admin_id')
                    ->nullable()
                    ->after('attendance_verified_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            // Fast index for held-balance queries (paid invoices not yet credited to wallet)
            $table->index(['service_provider_id', 'status', 'wallet_credited_at'], 'pi_held_balance_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('provider_invoices')) {
            return;
        }

        Schema::table('provider_invoices', function (Blueprint $table) {
            try {
                $table->dropIndex('pi_held_balance_idx');
            } catch (\Throwable $e) {
            }
            try {
                $table->dropIndex('pi_att_req_idx');
            } catch (\Throwable $e) {
            }
            try {
                $table->dropIndex('pi_att_deliv_idx');
            } catch (\Throwable $e) {
            }
            try {
                $table->dropIndex('pi_att_verified_idx');
            } catch (\Throwable $e) {
            }

            if (Schema::hasColumn('provider_invoices', 'attendance_verified_by_admin_id')) {
                $table->dropConstrainedForeignId('attendance_verified_by_admin_id');
            }

            $cols = array_values(array_filter([
                'attendance_verification_required',
                'attendance_code_hash',
                'attendance_code_sent_at',
                'attendance_code_channel',
                'attendance_code_delivery_status',
                'attendance_code_delivery_error',
                'attendance_code_message_id',
                'attendance_code_attempts',
                'attendance_code_locked_until',
                'attendance_verified_at',
            ], fn (string $c) => Schema::hasColumn('provider_invoices', $c)));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
