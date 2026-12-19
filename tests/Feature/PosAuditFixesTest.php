<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إصلاحات فحص 19 ديسمبر: صلاحيات الكاشير، الأرباح، رأس المال */
class PosAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    private function owner(): Admin
    {
        $o = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($o, 'admin');

        return $o;
    }

    private function product(float $price = 10, ?float $cost = 4, int $stock = 50): int
    {
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'منتج '.uniqid(), 'price' => $price, 'cost' => $cost, 'stock_qty' => $stock])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    private function sell(int $v, int $qty = 1, ?float $price = null, array $h = [], array $extra = []): \Illuminate\Testing\TestResponse
    {
        $item = ['variant_id' => $v, 'qty' => $qty] + ($price !== null ? ['price' => $price] : []);
        $total = ($price ?? (float) DB::table('product_variants')->where('id', $v)->value('price')) * $qty;

        return $this->postJson(self::API.'/sales', ['items' => [$item], 'payments' => [['method' => 'cash', 'amount' => $total]]] + ($price !== null ? ['discount_reason' => 'x'] : []) + $extra, $h);
    }

    private function cashier(string $pin = '1234', string $role = 'cashier'): array
    {
        $this->postJson(self::API.'/cashiers', ['name' => 'ك'.$pin, 'pin' => $pin, 'role' => $role])->assertOk();
        $tok = $this->postJson(self::API.'/pin/login', ['pin' => $pin])->assertOk()->json('token');

        return ['X-POS-User' => $tok];
    }

    // ===== صلاحيات الكاشير =====

    public function test_pin_cashier_cannot_hard_delete_or_leave_pos(): void
    {
        $this->owner();
        $v = $this->product();
        $sid = $this->sell($v)->assertCreated()->json('sale.id');
        $h = $this->cashier();
        $this->deleteJson(self::API."/sales/$sid", [], $h)->assertForbidden();
        $this->postJson(self::API.'/sales/bulk-delete', ['all' => true], $h)->assertForbidden();
        $cid = DB::table('pos_customers')->insertGetId(['name' => 'c', 'phone' => '96550000009', 'created_at' => now(), 'updated_at' => now()]);
        $this->deleteJson(self::API."/customers/$cid", [], $h)->assertForbidden();
        $this->assertSame(1, DB::table('pos_sales')->count());
        // خارج نقطة البيع: ممنوع، حتى بدون الرأس (الكاشير مربوط بجلسة اللوحة)
        $this->getJson('/api/admin/settings', $h)->assertForbidden()->assertJsonPath('error.code', 'cashier_only');
        $this->getJson('/api/admin/backups')->assertForbidden();
        $this->getJson(self::API.'/reports/profit')->assertForbidden();
        $this->getJson(self::API.'/boot', $h)->assertJsonPath('can.see_cost', false);
        $this->getJson('/api/admin/auth/me')->assertJsonPath('pos_pin.role', 'cashier');
        // خروج الكاشير: الجهاز يبقى مقفلاً (لا يرجع لصلاحيات المالك)
        $this->postJson(self::API.'/pin/logout', [], $h)->assertOk();
        $this->getJson('/api/admin/settings')->assertStatus(423);
        $this->getJson(self::API.'/sales')->assertStatus(423);
        $this->getJson(self::API.'/pin/status')->assertJsonPath('required', true);
        // كلمة مرور المالك تفتح الجهاز
        $this->postJson(self::API.'/pin/reset', ['password' => 'x12345678'])->assertOk();
        $this->getJson('/api/admin/settings')->assertOk();
        $this->deleteJson(self::API."/sales/$sid")->assertOk();
    }

    public function test_cashier_cost_hidden_and_discounts_need_supervisor(): void
    {
        $this->owner();
        $v = $this->product(10, 4);
        $sb = $this->sell($v, 1, 3, [], ['override' => true])->assertCreated()->json('sale.id');   // المالك يبيع بأقل من التكلفة
        $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'ahmad', 'login_password' => 'pass-1234'])->assertOk();
        $this->postJson(self::API.'/cashiers', ['name' => 'مشرف', 'pin' => '9999', 'role' => 'supervisor'])->assertOk();
        Auth::guard('admin')->logout();
        $this->actingAs(Admin::where('username', 'ahmad')->first(), 'admin');
        $this->assertArrayNotHasKey('cost', $this->getJson(self::API."/sales/$sb")->assertOk()->json('sale.meta.below_cost.0'));
        // خصم 10% مسموح، أكبر = موافقة مشرف (نفس الرد تحت التكلفة وفوقها)
        $this->sell($v, 1, 9)->assertCreated();
        $this->sell($v, 1, 5)->assertForbidden()->assertJsonPath('error.code', 'approval_required');
        $a = $this->sell($v, 1, 3.999)->assertForbidden()->json('error.message');
        $this->assertSame($a, $this->sell($v, 1, 5)->json('error.message'));
        $this->sell($v, 1, 5, ['X-POS-Approve' => '0000'])->assertForbidden();
        $ok = $this->sell($v, 1, 5, ['X-POS-Approve' => '9999'])->assertCreated()->json('sale.id');
        // إلغاء الفاتورة: رمز المشرف
        $this->postJson(self::API."/sales/$ok/void", ['reason' => 'غلط بالفاتورة'])->assertForbidden()->assertJsonPath('error.code', 'approval_required');
        $vd = $this->sell($v, 1, 9)->assertCreated()->json('sale.id');
        $this->postJson(self::API."/sales/$vd/void", ['reason' => 'غلط بالفاتورة'], ['X-POS-Approve' => '9999'])->assertOk();
        // المرتجع يحتاج مشرف
        $item = DB::table('pos_sale_items')->where('sale_id', $ok)->value('id');
        $this->postJson(self::API."/sales/$ok/return", ['items' => [['item_id' => $item, 'qty' => 1]], 'method' => 'cash'])->assertForbidden()->assertJsonPath('error.code', 'approval_required');
        $this->postJson(self::API."/sales/$ok/return", ['items' => [['item_id' => $item, 'qty' => 1]], 'method' => 'cash'], ['X-POS-Approve' => '9999'])->assertOk();
    }

    // ===== الأرباح =====

    private function today(): string
    {
        return now('Asia/Kuwait')->toDateString();
    }

    public function test_damaged_return_is_a_loss(): void
    {
        $this->owner();
        $v = $this->product(250, 200, 5);
        $id = $this->sell($v)->assertCreated()->json('sale.id');
        $item = DB::table('pos_sale_items')->where('sale_id', $id)->value('id');
        $this->postJson(self::API."/sales/$id/return", ['items' => [['item_id' => $item, 'qty' => 1, 'damaged' => true]], 'method' => 'cash'])->assertOk();
        $p = (new \App\Services\Systempos\Reports)->profit($this->today(), $this->today(), false);
        $this->assertEquals(-200, $p['net_profit']);
        $this->assertEquals(-200, $this->getJson(self::API."/sales/$id")->json('sale.profit'));
        // حذف الفاتورة نهائياً: التالف لا يرجع للمخزون كأنه سليم
        $this->assertEquals(4, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->deleteJson(self::API."/sales/$id")->assertOk();
        $this->assertEquals(4, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
    }

    public function test_delivery_refund_same_profit_everywhere(): void
    {
        $this->owner();
        $v = $this->product(100, 60, 5);
        $id = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'cod' => true, 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3],
            'payments' => [['method' => 'cash', 'amount' => 102]]])->assertCreated()->json('sale.id');
        $item = DB::table('pos_sale_items')->where('sale_id', $id)->value('id');
        $this->postJson(self::API."/sales/$id/return", ['items' => [['item_id' => $item, 'qty' => 1]], 'method' => 'cash'])->assertOk();
        $R = new \App\Services\Systempos\Reports;
        $d = $this->today();
        $p = $R->profit($d, $d, false);
        $this->assertEquals(-3, $p['net_profit']);
        $this->assertEquals(0, $p['products_revenue']);
        $this->assertEquals(-3, $R->cashiers($d, $d)['totals']['net']);
        $b = $R->breakdown($d, $d, 'product')[0];
        $this->assertEquals(-3, round($b['revenue'] - $b['cost'], 3));
        $this->assertEquals(-3, $R->invoices($d, $d, 'pos')['invoices'][0]['profit']);
    }

    public function test_missing_cost_fills_once_and_fees_and_void(): void
    {
        $this->owner();
        $v = $this->product(10, null, 5);
        $id = $this->sell($v)->assertCreated()->json('sale.id');
        // أول تكلفة تُسجّل للمنتج تثبت على الفاتورة القديمة
        $this->postJson(self::API."/products/".DB::table('product_variants')->where('id', $v)->value('product_id'), ['name_ar' => 'x', 'price' => 10, 'cost' => 7])->assertOk();
        $this->assertEquals(7, (float) DB::table('pos_sale_items')->where('sale_id', $id)->value('unit_cost'));
        $this->assertEquals(3, $this->getJson(self::API."/sales/$id")->json('sale.profit'));
        $this->assertEquals(3, $this->getJson(self::API.'/sales')->json('sales.0.profit'));
        // عمولة كي نت: تبويب الأرباح = حسب الكاشير، والفاتورة الملغاة لا تُحسب عمولتها
        $w = $this->product(10, 4, 5);
        $k = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $w, 'qty' => 1]], 'payments' => [['method' => 'knet', 'amount' => 10]]])->assertCreated()->json('sale.id');
        DB::table('pos_sale_payments')->where('sale_id', $k)->update(['fee' => 1]);
        $R = new \App\Services\Systempos\Reports;
        $d = $this->today();
        $this->assertEquals($R->profit($d, $d, false)['net_profit'], $R->cashiers($d, $d)['totals']['net']);
        $this->postJson(self::API."/sales/$k/void", ['reason' => 'غيّر رأيه'])->assertOk();
        $this->assertEquals(0, $R->profit($d, $d, false)['fees']);
        $this->assertEquals(3, $R->profit($d, $d, false)['net_profit']);
        // الرقابة بعد المرتجع
        $m = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $w, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated()->json('sale.id');
        $this->postJson(self::API."/sales/$m/return", ['items' => [['item_id' => DB::table('pos_sale_items')->where('sale_id', $m)->value('id'), 'qty' => 1]], 'method' => 'cash'])->assertOk();
        $this->assertEquals(3 + 6, $R->control($d, $d)['cashiers'][0]['profit']);
    }

    public function test_return_blocked_when_sale_month_locked(): void
    {
        $this->owner();
        $v = $this->product();
        $id = $this->sell($v)->assertCreated()->json('sale.id');
        DB::table('pos_sales')->where('id', $id)->update(['completed_at' => now()->subMonths(2)]);
        $this->putJson(self::API.'/settings', ['locked_until' => now()->subMonths(2)->toDateString()])->assertOk();
        $item = DB::table('pos_sale_items')->where('sale_id', $id)->value('id');
        $this->postJson(self::API."/sales/$id/return", ['items' => [['item_id' => $item, 'qty' => 1]], 'method' => 'cash'])->assertStatus(422);
    }

    // ===== رأس المال =====

    private function buy(int $pid, int $qty, float $cost): int
    {
        return $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $pid, 'qty' => $qty, 'unit_cost' => $cost]]])->assertCreated()->json('purchase.id');
    }

    private function cap(int $vid): float
    {
        $v = DB::table('product_variants')->find($vid);

        return round($v->stock_qty * (float) $v->cost, 3);
    }

    public function test_purchase_cancel_and_purge_after_sale_keep_cost(): void
    {
        $this->owner();
        foreach (['cancel', 'purge'] as $how) {
            $pid = $this->postJson('/api/admin/products', ['name_ar' => 'جوال '.$how, 'price' => 100, 'stock_qty' => 0])->assertCreated()->json('product.id');
            $vid = (int) DB::table('product_variants')->where('product_id', $pid)->value('id');
            $this->buy($pid, 10, 3);
            $po = $this->buy($pid, 10, 5);
            $this->sell($vid, 9)->assertCreated();
            $this->postJson(self::API."/purchases/$po/$how")->assertOk();
            $v = DB::table('product_variants')->find($vid);
            $this->assertEquals(1, $v->stock_qty);
            $this->assertEquals(4, (float) $v->cost, "$how: القطعة الباقية بالمتوسط (كانت تصير صفر)");
        }
        // بدون بيع بعدها: نعكس الفاتورة بالضبط
        $pid = $this->postJson('/api/admin/products', ['name_ar' => 'شاحن', 'price' => 10, 'stock_qty' => 0])->assertCreated()->json('product.id');
        $vid = (int) DB::table('product_variants')->where('product_id', $pid)->value('id');
        $this->buy($pid, 10, 3);
        $po = $this->buy($pid, 10, 5);
        $this->postJson(self::API."/purchases/$po/cancel")->assertOk();
        $this->assertEquals(3, (float) DB::table('product_variants')->where('id', $vid)->value('cost'));
    }

    public function test_return_restocks_at_sold_cost_and_used_edit(): void
    {
        $this->owner();
        $pid = $this->postJson('/api/admin/products', ['name_ar' => 'جوال', 'price' => 100, 'stock_qty' => 0])->assertCreated()->json('product.id');
        $vid = (int) DB::table('product_variants')->where('product_id', $pid)->value('id');
        $this->buy($pid, 1, 10);
        $s = $this->sell($vid)->assertCreated()->json('sale');
        $this->buy($pid, 5, 20);
        $this->postJson(self::API.'/sales/'.$s['id'].'/return', ['items' => [['item_id' => $s['items'][0]['id'], 'qty' => 1]], 'method' => 'cash'])->assertOk();
        $this->assertEquals(110, round($this->cap($vid)));
        // جهاز مستعمل: 2 × 100 ثم زيادة الكمية لـ 3 بسعر 130 = 330 (كانت 390)
        $u = $this->postJson(self::API.'/used', ['name' => 'آيفون', 'cost' => 100, 'price' => 150, 'qty' => 2, 'serials' => []])->assertCreated()->json('device.id');
        $uv = (int) DB::table('product_variants')->where('product_id', $u)->value('id');
        $this->postJson(self::API."/used/$u", ['name' => 'آيفون', 'cost' => 130, 'price' => 150, 'qty' => 3, 'serials' => []])->assertOk();
        $this->assertEquals(330, $this->cap($uv));
    }

    public function test_stale_form_qty_does_not_undo_a_sale(): void
    {
        $this->owner();
        $pid = $this->postJson('/api/admin/products', ['name_ar' => 'سماعة', 'price' => 10, 'cost' => 4, 'stock_qty' => 5])->assertCreated()->json('product.id');
        $vid = (int) DB::table('product_variants')->where('product_id', $pid)->value('id');
        // النموذج فُتح والكمية 5، انباعت قطعة، ثم المستخدم حفظ السعر بدون ما يغيّر الكمية
        $this->sell($vid)->assertCreated();
        $this->patchJson("/api/admin/products/$pid/quick", ['price' => 12, 'stock_qty' => 5, 'stock_qty_was' => 5])->assertOk();
        $this->assertEquals(4, DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
        // زاد الكمية +3 من 5 (النموذج القديم) ← 4 + 3
        $this->patchJson("/api/admin/products/$pid/quick", ['price' => 12, 'stock_qty' => 8, 'stock_qty_was' => 5])->assertOk();
        $this->assertEquals(7, DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
    }
}
