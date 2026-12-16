<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * حساب خاص للكاشير: admins.role = cashier (يدخل باسم مستخدم وكلمة مرور، ويرى نقطة البيع فقط — Middleware CashierScope)
 * الحساب مربوط بكاشير نقطة البيع عبر pos_users.admin_id
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admins') && DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE admins MODIFY role ENUM('owner','manager','staff','cashier') NOT NULL DEFAULT 'staff'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admins') && DB::getDriverName() === 'mysql') {
            DB::table('admins')->where('role', 'cashier')->update(['role' => 'staff', 'is_active' => false]);
            DB::statement("ALTER TABLE admins MODIFY role ENUM('owner','manager','staff') NOT NULL DEFAULT 'staff'");
        }
    }
};
