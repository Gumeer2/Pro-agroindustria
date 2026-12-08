<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connected_devices', function (Blueprint $table) {
            if (!Schema::hasColumn('connected_devices', 'session_id')) {
                $table->string('session_id', 100)->nullable()->after('user_id');
            }
            if (!Schema::hasColumn('connected_devices', 'force_logout')) {
                $table->boolean('force_logout')->default(false)->after('last_url');
            }
            if (!Schema::hasColumn('connected_devices', 'is_banned')) {
                $table->boolean('is_banned')->default(false)->after('force_logout')->index();
            }
            if (!Schema::hasColumn('connected_devices', 'banned_at')) {
                $table->timestamp('banned_at')->nullable()->after('is_banned');
            }
            if (!Schema::hasColumn('connected_devices', 'ban_reason')) {
                $table->string('ban_reason', 255)->nullable()->after('banned_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('connected_devices', function (Blueprint $table) {
            $table->dropColumn(['session_id', 'force_logout', 'is_banned', 'banned_at', 'ban_reason']);
        });
    }
};
