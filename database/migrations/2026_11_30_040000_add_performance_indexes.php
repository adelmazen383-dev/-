<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function safeAddIndex(string $table, array $columns, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return;
            }
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($columns, $indexName) {
                $t->index($columns, $indexName);
            });
        } catch (\Throwable) {
            // Index already exists — idempotent
        }
    }

    private function safeDropIndex(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($indexName) {
                $t->dropIndex($indexName);
            });
        } catch (\Throwable) {
            // Ignore if absent
        }
    }

    public function up(): void
    {
        // Contracts lookup & reporting indexes
        $this->safeAddIndex('contracts', ['status', 'end_date'], 'contracts_status_end_date_idx');
        $this->safeAddIndex('contracts', ['status', 'created_at'], 'contracts_status_created_at_idx');
        $this->safeAddIndex('contracts', ['signed_at'], 'contracts_signed_at_idx');

        // Customers lookup indexes
        $this->safeAddIndex('customers', ['type', 'name'], 'customers_type_name_idx');
        $this->safeAddIndex('customers', ['email'], 'customers_email_idx');

        // Core invoices lookup indexes
        $this->safeAddIndex('invoices', ['status', 'created_at'], 'invoices_status_created_at_idx');
        $this->safeAddIndex('invoices', ['user_id', 'created_at'], 'invoices_user_created_at_idx');
        $this->safeAddIndex('invoices', ['phone'], 'invoices_phone_idx');

        // Service Providers & Invoices composite indexes
        $this->safeAddIndex('service_providers', ['is_active', 'subscription_status', 'subscription_ends_at'], 'sp_active_sub_ends_idx');
        $this->safeAddIndex('service_providers', ['wallet_balance'], 'sp_wallet_balance_idx');
        $this->safeAddIndex('provider_invoices', ['service_provider_id', 'status', 'created_at'], 'pi_provider_status_created_idx');
        $this->safeAddIndex('provider_wallet_transactions', ['service_provider_id', 'created_at'], 'pwt_provider_created_idx');

        // Password reset token cleanup index
        $this->safeAddIndex('password_reset_tokens', ['created_at'], 'prt_created_at_idx');
    }

    public function down(): void
    {
        $this->safeDropIndex('contracts', 'contracts_status_end_date_idx');
        $this->safeDropIndex('contracts', 'contracts_status_created_at_idx');
        $this->safeDropIndex('contracts', 'contracts_signed_at_idx');
        $this->safeDropIndex('customers', 'customers_type_name_idx');
        $this->safeDropIndex('customers', 'customers_email_idx');
        $this->safeDropIndex('invoices', 'invoices_status_created_at_idx');
        $this->safeDropIndex('invoices', 'invoices_user_created_at_idx');
        $this->safeDropIndex('invoices', 'invoices_phone_idx');
        $this->safeDropIndex('service_providers', 'sp_active_sub_ends_idx');
        $this->safeDropIndex('service_providers', 'sp_wallet_balance_idx');
        $this->safeDropIndex('provider_invoices', 'pi_provider_status_created_idx');
        $this->safeDropIndex('provider_wallet_transactions', 'pwt_provider_created_idx');
        $this->safeDropIndex('password_reset_tokens', 'prt_created_at_idx');
    }
};
