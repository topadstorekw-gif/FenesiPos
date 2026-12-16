<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مراجعة طلبات الإرجاع، الرد على أسئلة المنتجات، إدارة التطبيق — من اللوحة (جهة العميل حُذفت مع المتجر) */
class OrderRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function product(float $price, int $stock = 50, array $over = []): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('products')->insertGetId($over + ['slug' => "q{$n}", 'name_ar' => "منتج {$n}", 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "QS{$n}", 'price' => $price, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** طلب متجر مكتمل (طلبات المتجر حُذفت: إدخال مباشر) */
    private function completedOrder(int $pid): object
    {
        $id = DB::table('orders')->insertGetId([
            'order_number' => (string) random_int(100000, 999999), 'status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 20, 'discount' => 0, 'shipping_fee' => 2, 'total' => 22,
            'customer_name' => 'سالم علي', 'customer_email' => 'buyer@x.com', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW',
            'shipping_address' => json_encode(['country_name' => 'الكويت'], JSON_UNESCAPED_UNICODE), 'created_at' => now()->subDays(3), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $id, 'product_id' => $pid, 'name_ar' => 'منتج', 'sku' => 'X', 'unit_price' => 10, 'qty' => 2, 'line_total' => 20]);

        return DB::table('orders')->find($id);
    }

    public function test_admin_reviews_return_request(): void
    {
        $o = $this->completedOrder($this->product(10));
        $item = DB::table('order_items')->where('order_id', $o->id)->value('id');
        // طلب الإرجاع كما كان يحفظه OrderRequests::requestReturn من صفحة الطلب (حُذفت مع المتجر)
        DB::table('return_requests')->insert(['order_id' => $o->id, 'type' => 'return', 'reason' => 'defective', 'note' => 'لا يشحن',
            'items' => json_encode([['item_id' => $item, 'name' => 'منتج', 'qty' => 1]], JSON_UNESCAPED_UNICODE),
            'images' => json_encode(['uploads/returns/a.webp']), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/admin/returns')->assertUnauthorized();
        $this->actingAs($this->admin(), 'admin');
        $list = $this->getJson('/api/admin/returns')->assertOk();
        $this->assertSame(1, $list->json('counts.pending'));
        $id = $list->json('returns.0.id');
        $this->putJson("/api/admin/returns/{$id}", ['status' => 'approved', 'admin_note' => 'أرسل المنتج للمحل', 'notify' => false])->assertOk();
        $this->assertSame('approved', DB::table('return_requests')->where('id', $id)->value('status'));
        $this->putJson('/api/admin/returns-settings', ['customer_cancel' => true, 'returns_enabled' => true, 'returns_days' => 1])->assertOk();
        $this->assertSame(1, (int) app(Settings::class)->get('orders')['returns_days']);
    }

    public function test_admin_answers_and_deletes_product_question(): void
    {
        $p = $this->product(10);
        // سؤال العميل كما كان يحفظه ProductQuestionController من صفحة المنتج (حُذفت مع المتجر)
        DB::table('product_questions')->insert(['product_id' => $p, 'name' => 'منى', 'question' => 'هل يدعم الشحن السريع؟', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/admin/questions?status=pending')->assertUnauthorized();
        $this->actingAs($this->admin('staff'), 'admin');
        $id = $this->getJson('/api/admin/questions?status=pending')->assertOk()->json('questions.0.id');
        $this->putJson("/api/admin/questions/{$id}", ['answer' => 'نعم، يدعم 20 واط.'])->assertOk();
        $q = DB::table('product_questions')->find($id);
        $this->assertSame('نعم، يدعم 20 واط.', $q->answer);
        $this->assertSame('published', $q->status);
        $this->deleteJson("/api/admin/questions/{$id}")->assertOk();
        $this->assertNull(DB::table('product_questions')->find($id));
    }

    public function test_app_control_popup_and_stats(): void
    {
        $this->getJson('/api/admin/app-manage')->assertUnauthorized();
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/app-manage')->assertForbidden();
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/app-manage')->assertOk();
        $this->putJson('/api/admin/app-manage/control', ['min_version' => 'abc'])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/control', ['min_version' => '0.11.0', 'latest_version' => '0.12', 'update_message' => 'حدّث',
            'maintenance' => true, 'maintenance_message' => 'صيانة'])->assertOk();
        $this->putJson('/api/admin/app-manage/popup', ['enabled' => true, 'image' => 'javascript:x', 'frequency' => 'once'])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/popup', ['enabled' => true, 'image' => 'uploads/a.webp', 'link' => '/deals', 'button' => 'تسوّق', 'frequency' => 'daily'])->assertOk();

        $this->assertSame(0, $this->getJson('/api/settings/public')->json('app.card_style'));
        $this->putJson('/api/admin/app-manage/card-style', ['card_style' => 13])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/card-style', ['card_style' => 7])->assertOk();

        $pub = $this->getJson('/api/settings/public')->assertOk();
        $this->assertSame(7, $pub->json('app.card_style'));
        // خط التطبيق
        $this->assertSame(0, $pub->json('app.font_style'));
        $this->putJson('/api/admin/app-manage/font-style', ['font_style' => 3])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/font-style', ['font_style' => 2])->assertOk();
        $this->assertSame(2, $this->getJson('/api/settings/public')->json('app.font_style'));
        $this->assertSame(7, $this->getJson('/api/settings/public')->json('app.card_style'));
        // شكل الشريط السفلي وصفحة الأقسام
        $this->assertSame(0, $pub->json('app.nav_style'));
        $this->assertSame(0, $pub->json('app.cats_style'));
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 8])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 7])->assertOk();
        $this->assertSame(7, $this->getJson('/api/settings/public')->json('app.nav_style'));
        $this->putJson('/api/admin/app-manage/look', [])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 5])->assertOk();
        $this->putJson('/api/admin/app-manage/look', ['cats_style' => 3])->assertOk();
        $p2 = $this->getJson('/api/settings/public');
        $this->assertSame(5, $p2->json('app.nav_style'));
        $this->assertSame(3, $p2->json('app.cats_style'));
        $this->assertSame(2, $p2->json('app.font_style'));
        $this->assertSame('0.11.0', $pub->json('app.min_version'));
        $this->assertTrue($pub->json('app.maintenance'));
        $this->assertSame('daily', $pub->json('app_popup.frequency'));
        $this->assertStringEndsWith('/uploads/a.webp', $pub->json('app_popup.image'));

        // إحصاءات التطبيق: جهاز مسجّل (تسجيله من التطبيق /api/app/devices حُذف مع المتجر: إدخال مباشر)
        DB::table('app_devices')->insert(['token' => str_repeat('t', 40), 'platform' => 'android', 'app_version' => '0.11.0', 'created_at' => now(), 'last_seen_at' => now()]);

        $st = $this->getJson('/api/admin/app-manage/stats')->assertOk();
        $this->assertSame(1, $st->json('devices.total'));
    }
}
