<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صلاحيات كل كاشير (تشغيل/إيقاف من «الكاشيرية») — PosPerms */
class PosPermsTest extends TestCase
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

    private function product(): int
    {
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'منتج '.uniqid(), 'price' => 10, 'cost' => 4, 'stock_qty' => 50])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    private function sale(int $v, array $h = [], bool $unpaid = false): int
    {
        return (int) $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]]] + ($unpaid ? ['unpaid' => true, 'payments' => [['method' => 'credit']]] : ['payments' => [['method' => 'cash', 'amount' => 10]]]), $h)
            ->assertCreated()->json('sale.id');
    }

    private function perms(int $id, array $perms): void
    {
        DB::table('pos_users')->where('id', $id)->update(['perms' => json_encode($perms)]);
    }

    public function test_owner_saves_perms_and_defaults_by_role(): void
    {
        $this->owner();
        $id = $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'pin' => '1234', 'role' => 'cashier', 'perms' => ['returns' => true, 'see_cost' => true, 'bogus' => true]])
            ->assertOk()->json('id');
        $d = $this->getJson(self::API.'/cashiers')->assertOk()->json();
        $this->assertTrue($d['cashiers'][0]['perms']['returns']);
        $this->assertTrue($d['cashiers'][0]['perms']['see_cost']);
        $this->assertTrue($d['cashiers'][0]['perms']['view_sales']);   // افتراضي الكاشير
        $this->assertFalse($d['cashiers'][0]['perms']['void']);
        $this->assertArrayNotHasKey('bogus', json_decode(DB::table('pos_users')->where('id', $id)->value('perms'), true));
        $this->assertCount(count(\App\Services\Systempos\PosPerms::KEYS), $d['perm_list']);
        $this->assertTrue($d['perm_defaults']['manager']['delete']);
        $this->assertFalse($d['perm_defaults']['supervisor']['delete']);

        // المدير (حساب لوحة) لا يعطي «الحذف النهائي»
        $m = Admin::create(['name' => 'M', 'email' => 'm@x.com', 'password' => bcrypt('x12345678'), 'role' => 'manager', 'is_active' => true]);
        $this->actingAs($m, 'admin');
        $this->postJson(self::API.'/cashiers', ['id' => $id, 'name' => 'أحمد', 'role' => 'cashier', 'perms' => ['delete' => true]])->assertStatus(422);
    }

    public function test_pin_cashier_perms_are_enforced(): void
    {
        $this->owner();
        $v = $this->product();
        $sid = $this->sale($v);
        $due = $this->sale($v, [], true);
        $id = $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'pin' => '1234', 'role' => 'cashier'])->json('id');
        $this->postJson(self::API.'/cashiers', ['name' => 'مشرف', 'pin' => '8765', 'role' => 'supervisor'])->assertOk();
        $h = ['X-POS-User' => $this->postJson(self::API.'/pin/login', ['pin' => '1234'])->json('token')];

        // الافتراضي: الفواتير نعم، المشتريات/التقارير/المنتجات لا، الإلغاء برمز مشرف
        $this->getJson(self::API.'/sales', $h)->assertOk();
        $this->getJson(self::API.'/purchases', $h)->assertForbidden()->assertJsonPath('error.code', 'cashier_forbidden');
        $this->getJson(self::API.'/reports/profit', $h)->assertForbidden();
        $this->getJson(self::API.'/settings', $h)->assertForbidden();
        $this->getJson('/api/admin/orders', $h)->assertForbidden()->assertJsonPath('error.code', 'cashier_only');
        $this->postJson(self::API."/sales/$sid/void", ['reason' => 'خطأ'], $h)->assertForbidden()->assertJsonPath('error.code', 'approval_required');
        $boot = $this->getJson(self::API.'/boot', $h)->assertOk()->json('can');
        $this->assertFalse($boot['purchases']);
        $this->assertTrue($boot['view_sales']);
        $this->assertFalse($boot['settings']);

        // المالك يشغّل: المشتريات، التقارير، التكلفة، الطلبات (عرض)، المنتجات، الإلغاء — ويوقف رؤية الفواتير والتحصيل
        $this->perms($id, ['purchases' => true, 'reports' => true, 'see_cost' => true, 'view_orders' => true, 'products' => true, 'void' => true, 'view_sales' => false, 'collect' => false]);
        $this->getJson(self::API.'/purchases', $h)->assertOk();
        $this->getJson(self::API.'/reports/profit', $h)->assertOk();
        $this->getJson(self::API.'/reports/capital', $h)->assertOk();
        $this->getJson(self::API.'/expenses', $h)->assertForbidden();
        $this->getJson(self::API.'/sales', $h)->assertForbidden();
        $this->getJson(self::API."/sales/$sid", $h)->assertForbidden();
        $this->getJson('/api/admin/orders', $h)->assertOk();
        $this->postJson('/api/admin/orders', [], $h)->assertForbidden();   // عرض فقط بدون «إدارة الطلبات»
        $this->getJson('/api/admin/products', $h)->assertOk();
        $this->getJson('/api/admin/settings', $h)->assertForbidden();
        $this->assertTrue($this->getJson(self::API.'/boot', $h)->json('can.see_cost'));
        $this->postJson(self::API."/sales/$due/pay", ['method' => 'cash', 'amount' => 10], $h)->assertForbidden()->assertJsonPath('error.code', 'approval_required');
        $this->postJson(self::API."/sales/$due/pay", ['method' => 'cash', 'amount' => 10], $h + ['X-POS-Approve' => '8765'])->assertOk();
        $this->postJson(self::API."/sales/$sid/void", ['reason' => 'خطأ'], $h)->assertOk();
        $this->deleteJson(self::API."/sales/$sid", [], $h)->assertForbidden();   // الحذف النهائي غير مفعّل

        // الحذف النهائي من المالك
        $this->perms($id, ['delete' => true]);
        $this->deleteJson(self::API."/sales/$sid", [], $h)->assertOk();
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('pos_perms.delete', true);
    }

    public function test_cashier_account_with_products_and_manage_orders(): void
    {
        $this->owner();
        $v = $this->product();
        $id = $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'ahmad', 'login_password' => 'pass-1234',
            'perms' => ['products' => true, 'manage_orders' => true, 'returns' => true]])->assertOk()->json('id');
        $acc = Admin::where('username', 'ahmad')->firstOrFail();
        $this->actingAs($acc, 'admin');

        // المنتجات: الإضافة والتعديل (admin.role لا يمنعه لأن المالك سمح) بدون رؤية التكلفة
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'جديد', 'price' => 5, 'stock_qty' => 2])->assertCreated()->json('product');
        $this->assertArrayNotHasKey('cost', $p);
        $this->getJson('/api/admin/products')->assertOk()->assertJsonPath('capital', null);
        $this->getJson('/api/admin/categories')->assertOk();
        $this->deleteJson('/api/admin/products/'.$p['id'])->assertForbidden();
        $this->getJson('/api/admin/orders')->assertOk();
        $this->getJson('/api/admin/overview')->assertForbidden();
        $this->getJson(self::API.'/purchases')->assertForbidden();

        // المرتجع بدون رمز مشرف (صلاحية مفعّلة)
        $sid = $this->sale($v);
        $item = (int) DB::table('pos_sale_items')->where('sale_id', $sid)->value('id');
        $this->postJson(self::API."/sales/$sid/return", ['items' => [['item_id' => $item, 'qty' => 1]]])->assertOk();

        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('pos_perms.products', true)->assertJsonPath('pos_perms.purchases', false);
        $this->assertSame($id, (int) DB::table('pos_users')->where('admin_id', $acc->id)->value('id'));
    }
}
