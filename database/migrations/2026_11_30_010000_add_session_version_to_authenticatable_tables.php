<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'session_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('session_version')->default(1)->after('remember_token');
            });
        }

        if (Schema::hasTable('service_providers') && ! Schema::hasColumn('service_providers', 'session_version')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->unsignedInteger('session_version')->default(1)->after('remember_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'session_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('session_version');
            });
        }

        if (Schema::hasTable('service_providers') && Schema::hasColumn('service_providers', 'session_version')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->dropColumn('session_version');
            });
        }
    }
};
