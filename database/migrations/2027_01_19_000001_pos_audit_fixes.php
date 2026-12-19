<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * إصلاحات فحص 19 ديسمبر:
 * - pos_sale_items.damaged_qty: القطع المرتجعة «تالف» — تكلفتها تبقى خسارة في الأرباح (كانت تختفي)
 *   + تعبئتها من حركات المخزون «تالف» القديمة.
 * - البنود اللي انباعت بدون تكلفة: تثبت على تكلفة المنتج الحالية (نفس الرقم اللي كانت التقارير تحسبه)،
 *   فصفحة الفاتورة = القائمة = التقارير ولا تتغير أرباحها لاحقاً.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_sale_items')) {
            return;
        }
        if (! Schema::hasColumn('pos_sale_items', 'damaged_qty')) {
            Schema::table('pos_sale_items', function (Blueprint $t) {
                $t->unsignedInteger('damaged_qty')->default(0)->after('returned_qty');
            });
            if (Schema::hasTable('pos_stock_movements')) {
                $rows = DB::table('pos_stock_movements')->where('type', 'damaged')->where('ref_type', 'sale')->whereNotNull('ref_id')->whereNotNull('variant_id')
                    ->groupBy('ref_id', 'variant_id')->selectRaw('ref_id, variant_id, -SUM(qty_change) as q')->get();
                foreach ($rows as $r) {
                    $left = (int) $r->q;
                    foreach (DB::table('pos_sale_items')->where('sale_id', $r->ref_id)->where('variant_id', $r->variant_id)->where('returned_qty', '>', 0)->orderBy('id')->get() as $it) {
                        if ($left <= 0) {
                            break;
                        }
                        $n = min($left, (int) $it->returned_qty);
                        DB::table('pos_sale_items')->where('id', $it->id)->update(['damaged_qty' => $n]);
                        $left -= $n;
                    }
                }
            }
        }
        $sales = DB::table('pos_sale_items as i')->join('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->whereNull('i.unit_cost')->whereNotNull('v.cost')->where('i.is_service', false)->distinct()->pluck('i.sale_id');
        if ($sales->isNotEmpty()) {
            DB::statement('UPDATE pos_sale_items i JOIN product_variants v ON v.id = i.variant_id SET i.unit_cost = v.cost WHERE i.unit_cost IS NULL AND v.cost IS NOT NULL AND i.is_service = 0');
            foreach ($sales->chunk(500) as $ids) {
                DB::statement('UPDATE pos_sales s SET s.cost_total = (SELECT COALESCE(SUM(i.qty * COALESCE(i.unit_cost, 0)), 0) FROM pos_sale_items i WHERE i.sale_id = s.id) WHERE s.id IN ('.$ids->map(fn ($x) => (int) $x)->implode(',').')');
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_sale_items', 'damaged_qty')) {
            Schema::table('pos_sale_items', fn (Blueprint $t) => $t->dropColumn('damaged_qty'));
        }
    }
};
