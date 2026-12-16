<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الكوبونات والعروض: إدارتها من لوحة التحكم (حساب السلة وطلبات المتجر حُذفت مع المتجر) */
class CouponsTest extends TestCase
{
    use RefreshDatabase;

    private int $catParent;
    private int $catChild;
    private int $brand;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
        $this->catParent = DB::table('categories')->insertGetId(['slug' => 'acc', 'name_ar' => 'إكسسوارات', 'created_at' => now(), 'updated_at' => now()]);
        $this->catChild = DB::table('categories')->insertGetId(['slug' => 'cables', 'name_ar' => 'كيابل', 'parent_id' => $this->catParent, 'created_at' => now(), 'updated_at' => now()]);
        $this->brand = DB::table('brands')->insertGetId(['slug' => 'anker', 'name' => 'Anker']);
    }

    private function product(float $price, array $over = [], ?float $compare = null, ?int $cat = null): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('products')->insertGetId($over + ['slug' => "p{$n}", 'name_ar' => "منتج {$n}", 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "SKU{$n}", 'price' => $price, 'compare_at_price' => $compare, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($cat) {
            DB::table('category_product')->insert(['category_id' => $cat, 'product_id' => $id]);
        }

        return $id;
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_admin_crud_and_permissions(): void
    {
        $p = $this->product(10);
        $this->getJson('/api/admin/coupons')->assertUnauthorized();

        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/coupons')->assertOk();
        $this->postJson('/api/admin/coupons', ['code' => 'X1X', 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertForbidden();

        $this->actingAs($this->admin('manager'), 'admin');
        $this->postJson('/api/admin/coupons', ['code' => 'bad code', 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['code' => 'P150', 'type' => 'percent', 'value' => 150, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['code' => 'PRD', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'products', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['is_auto' => true, 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);   // العرض يحتاج اسماً

        $id = $this->postJson('/api/admin/coupons', [
            'code' => 'vip-25', 'title' => 'كبار العملاء', 'type' => 'percent', 'value' => 25, 'max_discount' => 5, 'free_shipping' => true,
            'applies_to' => 'products', 'target_ids' => [$p], 'countries' => ['KW'], 'customer_scope' => 'registered', 'min_items' => 2,
            'usage_limit' => 100, 'per_customer_limit' => 1, 'starts_at' => '2026-01-01T10:00', 'ends_at' => '2027-01-01T10:00',
        ])->assertCreated()->assertJsonPath('coupon.code', 'VIP-25')->assertJsonPath('coupon.state', 'active')->json('coupon.id');
        $row = DB::table('coupons')->find($id);
        $this->assertSame('2026-01-01 07:00:00', (string) $row->starts_at);   // توقيت الكويت ← UTC
        $this->postJson('/api/admin/coupons', ['code' => 'VIP-25', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);

        $auto = $this->postJson('/api/admin/coupons', ['is_auto' => true, 'title' => 'عرض', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'all', 'customer_scope' => 'all'])
            ->assertCreated()->json('coupon');
        $this->assertStringStartsWith('OFFER-', $auto['code']);

        $this->putJson("/api/admin/coupons/{$id}", ['code' => 'VIP-25', 'type' => 'fixed', 'value' => 3, 'applies_to' => 'all', 'customer_scope' => 'all'])
            ->assertOk()->assertJsonPath('coupon.type', 'fixed')->assertJsonPath('coupon.target_ids', []);
        $this->patchJson("/api/admin/coupons/{$id}/active", ['active' => false])->assertOk();
        $this->getJson('/api/admin/coupons')->assertOk()->assertJsonPath('coupons.0.state', fn ($s) => in_array($s, ['active', 'off'], true));
        $this->putJson('/api/admin/coupons/settings', ['codes_enabled' => false, 'offers_enabled' => true])->assertOk()->assertJsonPath('settings.codes_enabled', false);
        $this->deleteJson("/api/admin/coupons/{$id}")->assertOk();
        $this->assertNull(DB::table('coupons')->find($id));
        $this->assertTrue(DB::table('audit_log')->where('entity', 'coupon')->where('action', 'coupon.create')->exists());
    }
}
