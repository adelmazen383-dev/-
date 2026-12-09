<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->boolean('is_on_trial')->default(false)->after('subscription_ends_at');
            $table->timestamp('trial_used_at')->nullable()->after('is_on_trial');

            $table->index(['is_on_trial', 'subscription_status'], 'sp_trial_status_idx');
            $table->index('trial_used_at', 'sp_trial_used_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->dropIndex('sp_trial_status_idx');
            $table->dropIndex('sp_trial_used_at_idx');
            $table->dropColumn(['is_on_trial', 'trial_used_at']);
        });
    }
};
