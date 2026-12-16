<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بوكس العروض في الصفحة الرئيسية: الإضافة والتعديل والترتيب والحذف من اللوحة/تطبيق الإدارة (عرضه للعملاء حُذف) */
class HomeDealsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function product(string $slug, float $price, ?float $old, int $stock = 5, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_deals_box(): void
    {
        $this->product('small-off', 9, 10);        // 10%
        $this->product('big-off', 5, 10);            // 50%
        $this->product('out-off', 1, 10, 0);         // 90% لكن نافد ← آخر شي
        $this->product('no-off', 10, null);
        $this->product('hidden-off', 1, 10, 5, false);

        // الموظف لا يضيف
        $this->actingAs($this->admin('staff'), 'admin');
        $this->postJson('/api/admin/home-sections', ['type' => 'deals'])->assertForbidden();

        $this->actingAs($this->admin(), 'admin');
        $this->postJson('/api/admin/home-sections', ['type' => 'deals', 'bg' => 'red'])->assertStatus(422)->assertJsonPath('error.fields.bg.0', 'اختر لوناً صحيحاً.');
        $r = $this->postJson('/api/admin/home-sections', ['type' => 'deals'])->assertCreated()
            ->assertJsonPath('section.type', 'deals')->assertJsonPath('section.title', 'أفضل العروض')
            ->assertJsonPath('section.bg', '#ec6b2c')->assertJsonPath('section.products', 3)->assertJsonPath('section.deletable', true);
        $id = $r->json('section.id');


        // التعديل: لون + عنوان + بدون رابط + عدد
        $this->postJson("/api/admin/home-sections/$id", ['title' => 'عروض الأسبوع', 'bg' => '#232F3E', 'item_limit' => 2, 'show_link' => false])
            ->assertOk()->assertJsonPath('section.bg', '#232f3e')->assertJsonPath('section.title', 'عروض الأسبوع');

        // الترتيب: لأعلى الصفحة
        $this->postJson("/api/admin/home-sections/$id/move", ['dir' => 'top'])->assertOk()->assertJsonPath('sections.0.id', $id);
        $this->getJson('/api/admin/home-sections')->assertOk()->assertJsonPath('sections.0.type', 'deals')->assertJsonPath('sections.0.bg', '#232f3e');

        // الحذف
        $this->deleteJson("/api/admin/home-sections/$id")->assertOk();
        $this->assertDatabaseMissing('home_sections', ['id' => $id]);
    }
}
