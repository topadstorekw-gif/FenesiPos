<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المصروف على كاشير معيّن (اختياري) — يظهر في «تقارير الشركة ← حسب الكاشير» قبل/بعد المصاريف */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_expenses') && ! Schema::hasColumn('pos_expenses', 'pos_user_id')) {
            Schema::table('pos_expenses', function (Blueprint $t) {
                $t->unsignedBigInteger('pos_user_id')->nullable()->after('admin_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_expenses', 'pos_user_id')) {
            Schema::table('pos_expenses', fn (Blueprint $t) => $t->dropColumn('pos_user_id'));
        }
    }
};
