<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حساب خاص للكاشير: يدخل باسم مستخدم وكلمة مرور ويرى نقطة البيع فقط (CashierScope + PosCashier) */
class CashierAccountTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    public function test_cashier_account_sees_only_pos_sell(): void
    {
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'سماعة', 'price' => 10, 'cost' => 4, 'stock_qty' => 5])->assertCreated()->json('product');
        $v = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');

        // بدون كلمة مرور = خطأ، واسم المستخدم مكرر = خطأ
        $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'ahmad'])
            ->assertStatus(422)->assertJsonPath('error.fields.login_password.0', 'اكتب كلمة مرور للكاشير (8 أحرف على الأقل).');
        $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'o@x.com', 'login_password' => 'pass-1234'])
            ->assertStatus(422);
        $id = $this->postJson(self::API.'/cashiers', ['name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'Ahmad', 'login_password' => 'pass-1234'])
            ->assertOk()->json('id');
        $acc = Admin::where('username', 'ahmad')->firstOrFail();
        $this->assertSame('cashier', $acc->role);
        $this->assertSame($acc->id, (int) DB::table('pos_users')->where('id', $id)->value('admin_id'));
        $this->getJson(self::API.'/cashiers')->assertOk()->assertJsonPath('cashiers.0.login.username', 'ahmad')->assertJsonPath('cashiers.0.login.enabled', true);

        // الدخول باسم المستخدم (بدون رمز بريد)
        Auth::guard('admin')->logout();
        $this->postJson('/api/admin/auth/login', ['login' => 'ahmad', 'password' => 'pass-1234', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', false);
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('admin.role', 'cashier')->assertJsonPath('lock.enabled', false);

        // نقطة البيع: هو نفسه الكاشير بدون PIN
        $this->getJson(self::API.'/pin/status')->assertOk()->assertJsonPath('user.id', $id)->assertJsonPath('account', true);
        $this->getJson(self::API.'/boot')->assertOk()->assertJsonPath('can.see_cost', false);
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]])
            ->assertCreated()->json('sale');
        $this->assertSame($id, (int) DB::table('pos_sales')->where('id', $sale['id'])->value('pos_user_id'));
        $this->getJson(self::API.'/sales')->assertOk();

        // ممنوع: باقي اللوحة وصفحات المدير في نقطة البيع
        $this->getJson('/api/admin/products')->assertForbidden()->assertJsonPath('error.code', 'cashier_only');
        $this->getJson('/api/admin/settings')->assertForbidden();
        $this->getJson('/api/admin/orders')->assertForbidden();
        $this->getJson(self::API.'/purchases')->assertForbidden()->assertJsonPath('error.code', 'cashier_forbidden');
        $this->getJson(self::API.'/reports/profit')->assertForbidden();
        $this->getJson(self::API.'/cashiers')->assertForbidden();
        $this->postJson(self::API.'/products', ['name_ar' => 'x', 'price' => 1, 'stock_qty' => 1])->assertForbidden();

        // تطبيق الإدارة: يدخل لنقطة البيع فقط (التفاصيل في MobileCashierTest)
        $this->postJson('/api/mobile/auth/login', ['login' => 'ahmad', 'password' => 'pass-1234', 'device_id' => 'd', 'device_name' => 'iPhone', 'app_version' => '1.0.0'])
            ->assertOk()->assertJsonPath('permissions.pos_only', true);

        // المالك يوقف حساب الدخول ← ما يقدر يدخل
        Auth::guard('admin')->logout();
        $this->actingAs($owner, 'admin');
        $this->postJson(self::API.'/cashiers', ['id' => $id, 'name' => 'أحمد', 'role' => 'cashier', 'login_enabled' => false])->assertOk();
        $this->assertFalse((bool) $acc->fresh()->is_active);
        Auth::guard('admin')->logout();
        $this->postJson('/api/admin/auth/login', ['login' => 'ahmad', 'password' => 'pass-1234', 'gate' => 'admin'])->assertUnauthorized();
    }
}
