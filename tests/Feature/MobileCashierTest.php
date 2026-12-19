<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حساب الكاشير في تطبيق الإدارة: دخول + صلاحيات نقطة البيع من الخادم + منع باقي الأقسام */
class MobileCashierTest extends TestCase
{
    use RefreshDatabase;

    private const POS = '/api/mobile/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    private function cashier(string $role = 'cashier', bool $linked = true): Admin
    {
        $acc = Admin::create(['name' => 'أحمد', 'email' => 'cashier-x@pos.invalid', 'username' => 'ahmad', 'password' => bcrypt('pass-1234'), 'role' => 'cashier', 'is_active' => true]);
        if ($linked) {
            DB::table('pos_users')->insert(['name' => 'أحمد', 'role' => $role, 'pin_hash' => bcrypt('9999'), 'is_active' => true, 'admin_id' => $acc->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $acc;
    }

    private function login(): string
    {
        $r = $this->postJson('/api/mobile/auth/login', ['login' => 'ahmad', 'password' => 'pass-1234', 'device_id' => 'dev-c', 'device_name' => 'iPhone', 'app_version' => '0.0.1'])
            ->assertOk()->assertJsonPath('two_factor', false);

        return $r->json('token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    public function test_cashier_logs_in_with_pos_only_permissions(): void
    {
        $this->cashier();
        $t = $this->login();
        $me = $this->api($t)->getJson('/api/mobile/auth/me')->assertOk()
            ->assertJsonPath('admin.role', 'cashier')
            ->assertJsonPath('permissions.pos_only', true)
            ->assertJsonPath('permissions.orders_view', false)
            ->assertJsonPath('permissions.products_view', false)
            ->assertJsonPath('pos.user.role', 'cashier')
            ->assertJsonPath('pos.can.see_cost', false)
            ->assertJsonPath('pos.can.void', false)
            ->assertJsonPath('pos.can.returns', false)   // المرتجع يحتاج رمز مشرف افتراضياً (pin.cashier_returns)
            ->json('pos.pages');
        $this->assertSame(['sell', 'sales', 'customers', 'search'], $me);

        // مسموح: البيع والفواتير
        $this->api($t)->getJson(self::POS.'/boot')->assertOk()->assertJsonPath('can.see_cost', false);
        $this->api($t)->getJson(self::POS.'/sales')->assertOk();
        // ممنوع من الخادم (مو بس مخفي): الرئيسية والمزامنة وباقي اللوحة وصفحات المدير في نقطة البيع
        $this->api($t)->getJson('/api/mobile/dashboard')->assertForbidden()->assertJsonPath('error.code', 'cashier_only');
        $this->api($t)->getJson('/api/mobile/sync')->assertForbidden();
        $this->api($t)->getJson('/api/mobile/admin/orders')->assertForbidden()->assertJsonPath('error.code', 'cashier_only');
        $this->api($t)->getJson('/api/mobile/admin/products')->assertForbidden();
        $this->api($t)->getJson(self::POS.'/reports/profit')->assertForbidden()->assertJsonPath('error.code', 'cashier_forbidden');
        $this->api($t)->getJson(self::POS.'/purchases')->assertForbidden();
        $this->api($t)->getJson(self::POS.'/expenses')->assertForbidden();
    }

    public function test_supervisor_cashier_can_void_and_unlinked_cannot_login(): void
    {
        $this->cashier('supervisor');
        $t = $this->login();
        $this->api($t)->getJson('/api/mobile/auth/me')->assertOk()->assertJsonPath('pos.can.void', true)->assertJsonPath('pos.can.see_cost', true);   // المشرف افتراضياً يرى التكلفة (المالك يوقفها)

        DB::table('pos_users')->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/mobile/auth/login', ['login' => 'ahmad', 'password' => 'pass-1234', 'device_id' => 'dev-2', 'device_name' => 'iPhone', 'app_version' => '0.0.1'])
            ->assertForbidden()->assertJsonPath('error.code', 'cashier_unlinked');
    }

    public function test_owner_me_has_no_pos_block(): void
    {
        Admin::create(['name' => 'O', 'email' => 'o@x.com', 'username' => 'o', 'password' => bcrypt('pass-1234'), 'role' => 'owner', 'is_active' => true]);
        $r = $this->postJson('/api/mobile/auth/login', ['login' => 'o', 'password' => 'pass-1234', 'device_id' => 'dev-o', 'device_name' => 'iPhone', 'app_version' => '0.0.1'])->assertOk();
        $this->assertNull($r->json('pos'));
        $this->assertTrue($r->json('permissions.orders_view'));
    }
}
