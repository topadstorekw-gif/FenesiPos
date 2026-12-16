<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تنظيف النسخة (نقطة بيع فقط): جداول قديمة من واجهة المتجر لا يقرأها ولا يكتبها أي كود
 * — banners (بدّلها السلايدر)، carts / cart_items (السلة كانت في متصفح الزائر)، coupon_redemptions (الاستخدام يُحسب من الطلبات)،
 * shipping_methods (الشحن من الإعدادات) + عمود orders.shipping_method_id الفارغ دائماً.
 * لا تلمس نقطة البيع ولا الطلبات/العملاء/المنتجات/المخزون/الإعدادات. currencies تبقى (مربوطة بالطلبات والدول والمدفوعات).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'shipping_method_id')) {
            if (DB::getDriverName() === 'mysql') {
                $fk = DB::selectOne("SELECT CONSTRAINT_NAME AS n FROM information_schema.KEY_COLUMN_USAGE
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_method_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
                if ($fk) {
                    DB::statement('ALTER TABLE orders DROP FOREIGN KEY `'.$fk->n.'`');
                }
            }
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('shipping_method_id'));
        }
        foreach (['cart_items', 'carts', 'coupon_redemptions', 'banners', 'shipping_methods'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // لا رجوع: الجداول لم تكن مستخدمة، والنسخة الاحتياطية قبل التحديث تحفظها
    }
};
