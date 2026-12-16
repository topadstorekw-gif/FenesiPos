<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حساب المطوّر: admins.is_developer — مالك بكل الصلاحيات + صفحة «المطوّر» لقفل أقسام اللوحة (App\Services\DevLocks)
 * يُنشأ من السيرفر فقط: php artisan fenesipos:developer
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admins') && ! Schema::hasColumn('admins', 'is_developer')) {
            Schema::table('admins', function (Blueprint $t) {
                $t->boolean('is_developer')->default(false)->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'is_developer')) {
            Schema::table('admins', function (Blueprint $t) {
                $t->dropColumn('is_developer');
            });
        }
    }
};
