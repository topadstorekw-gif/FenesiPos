<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Google Merchant Center: إعدادات اللوحة وإحصاؤها (ملف /feeds وصفحة المنتج حُذفا مع المتجر) */
class MerchantFeedTest extends TestCase
{
    use RefreshDatabase;

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $cat = DB::table('categories')->insertGetId(['name_ar' => 'سماعات', 'slug' => 'headphones', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $brand = DB::table('brands')->insertGetId(['name' => 'Sony', 'slug' => 'sony', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $mk = function (string $slug, bool $visible = true, bool $img = true, float $price = 12.5, ?float $old = 15, int $stock = 4) use ($cat, $brand) {
            $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => "سماعة <b>{$slug}</b> & ستيريو", 'description_ar' => '<p>وصف <strong>رائع</strong></p><ul><li>بلوتوث</li></ul>',
                'category_id' => $cat, 'brand_id' => $brand, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "SKU-{$slug}", 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => $stock, 'weight_grams' => 300, 'created_at' => now(), 'updated_at' => now()]);
            if ($img) {
                DB::table('product_images')->insert([['product_id' => $id, 'url' => "uploads/{$slug}-1.webp", 'sort_order' => 0], ['product_id' => $id, 'url' => "uploads/{$slug}-2.webp", 'sort_order' => 1]]);
            }

            return $id;
        };
        $this->pid = $mk('wh-1000');
        $mk('no-img', true, false);
        $mk('hidden', false);
        $mk('out', true, true, 5, null, 0);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_eta_parsing(): void
    {
        $this->assertSame([1, 1], Merchant::etaDays('خلال 24 ساعة', [9, 9]));
        $this->assertSame([0, 1], Merchant::etaDays('خلال 3-4 ساعات', [9, 9]));
        $this->assertSame([3, 5], Merchant::etaDays('خلال 3-5 أيام عمل', [9, 9]));
        $this->assertSame([2, 4], Merchant::etaDays('٢-٤ أيام', [9, 9]));
        $this->assertSame([7, 14], Merchant::etaDays('1-2 أسبوع', [9, 9]));
        $this->assertSame([9, 9], Merchant::etaDays('قريباً', [9, 9]));
    }

    public function test_admin_settings_and_stats(): void
    {
        $owner = $this->admin();
        $r = $this->actingAs($owner, 'admin')->getJson('/api/admin/seo')->assertOk();
        $this->assertSame(2, $r->json('merchant.stats.included'));
        $this->assertSame(1, $r->json('merchant.stats.skipped.no_image'));
        $this->assertSame(1, $r->json('merchant.stats.out_of_stock'));
        $this->assertSame(url('/feeds/google.xml'), $r->json('merchant.feed_url'));

        $body = ['feed_enabled' => true, 'returns_enabled' => true, 'return_days' => 14, 'return_fees' => 'free', 'return_method' => 'mail', 'handling_min' => 2, 'handling_max' => 1];
        $this->putJson('/api/admin/seo/merchant', $body)->assertStatus(422);
        $this->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3]))->assertOk()->assertJsonPath('message', 'تم حفظ إعدادات تسوق جوجل.');
        $this->assertDatabaseHas('audit_log', ['action' => 'seo.merchant']);
        $m = Merchant::settings();
        $this->assertSame(14, (int) $m['return_days']);
        $this->assertSame('free', $m['return_fees']);
        $this->assertSame(3, (int) $m['handling_max']);
        $this->assertTrue((bool) $m['feed_enabled']);

        $this->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3, 'returns_enabled' => false, 'return_days' => null, 'feed_enabled' => false]))->assertOk();
        $m = Merchant::settings();
        $this->assertFalse((bool) $m['returns_enabled']);
        $this->assertFalse((bool) $m['feed_enabled']);

        $staff = $this->admin('staff');
        $this->actingAs($staff, 'admin')->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3]))->assertForbidden();
    }
}
