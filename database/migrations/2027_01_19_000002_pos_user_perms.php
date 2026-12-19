<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** صلاحيات كل كاشير يشغّلها المالك ويوقفها (App\Services\Systempos\PosPerms) — فاضي = الافتراضي حسب الدور */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_users') && ! Schema::hasColumn('pos_users', 'perms')) {
            Schema::table('pos_users', function (Blueprint $t) {
                $t->json('perms')->nullable()->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_users', 'perms')) {
            Schema::table('pos_users', fn (Blueprint $t) => $t->dropColumn('perms'));
        }
    }
};
