<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تقارير الشركة ← حسب الكاشير: المبيعات، رأس المال، الربح، حسب المنتج، المصاريف على الكاشير، قبل/بعد المصاريف */
class CashierProfitReportTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    public function test_profit_by_cashier_with_products_and_expenses(): void
    {
        $owner = Admin::create(['name' => 'المالك', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'شاحن', 'price' => 10, 'cost' => 4, 'stock_qty' => 20])->assertCreated()->json('product');
        $v = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $cid = $this->postJson(self::API.'/cashiers', ['name' => 'سارة', 'role' => 'cashier', 'login_enabled' => true, 'login_username' => 'sara', 'login_password' => 'pass-1234'])
            ->assertOk()->json('id');

        // المالك يبيع قطعتين
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated();
        // مصروف على الكاشير + مصروف عام
        $this->getJson(self::API.'/expense-categories')->assertOk()->assertJsonPath('cashiers.0.id', $cid);
        $this->postJson(self::API.'/expenses', ['title' => 'راتب سارة', 'amount' => 5, 'pos_user_id' => $cid])->assertCreated();
        $this->postJson(self::API.'/expenses', ['title' => 'كهرباء', 'amount' => 2])->assertCreated();
        $this->assertSame('سارة', collect($this->getJson(self::API.'/expenses')->assertOk()->json('expenses'))->firstWhere('title', 'راتب سارة')['cashier']);

        // سارة تبيع 3 قطع
        $this->actingAs(Admin::where('username', 'sara')->firstOrFail(), 'admin');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'payments' => [['method' => 'cash', 'amount' => 30]]])->assertCreated();
        $this->getJson(self::API.'/reports/cashiers')->assertForbidden();

        $this->actingAs($owner, 'admin');
        $d = $this->getJson(self::API.'/reports/cashiers')->assertOk();
        $rows = collect($d->json('cashiers'))->keyBy('key');
        $s = $rows['u'.$cid];
        $this->assertSame('سارة', $s['name']);
        $this->assertSame(1, $s['count']);
        $this->assertEquals(30, $s['sales']);
        $this->assertEquals(12, $s['cost']);
        $this->assertEquals(18, $s['profit']);
        $this->assertEquals(5, $s['expenses']);
        $this->assertEquals(13, $s['net']);
        $o = $rows['a'.$owner->id];
        $this->assertEquals(20, $o['sales']);
        $this->assertEquals(12, $o['profit']);
        $this->assertEquals(50, $d->json('totals.sales'));
        $this->assertEquals(20, $d->json('totals.cost'));
        $this->assertEquals(30, $d->json('totals.profit'));
        $this->assertEquals(5, $d->json('totals.expenses'));
        $this->assertEquals(2, $d->json('totals.general_expenses'));
        $this->assertEquals(23, $d->json('totals.net'));

        // تفاصيل كاشير واحد: حسب المنتج + مصاريفه
        $one = $this->getJson(self::API.'/reports/cashiers?key=u'.$cid)->assertOk();
        $one->assertJsonPath('cashier.name', 'سارة')->assertJsonPath('products.0.name', 'شاحن')->assertJsonPath('products.0.qty', 3)
            ->assertJsonPath('expenses.0.title', 'راتب سارة');
        $this->assertEquals(18, $one->json('products.0.profit'));
        $this->assertEquals(13, $one->json('totals.net'));
    }
}
