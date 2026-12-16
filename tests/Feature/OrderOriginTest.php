<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\TrafficSource;
use App\Services\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مصدر الطلب: الموقع/أندرويد/آيفون، القناة (جوجل، تيك توك، واتساب…)، IP والجهاز والمتصفح — للمالك والمدير */
class OrderOriginTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE_IG = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 312.0.0.32.112';
    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-S918B Build/UP1A.231005.007) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36';
    private const WIN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    /**
     * طلب متجر/تطبيق كما كان يحفظه POST /api/orders مع OrderOrigin::capture (حُذف مع المتجر): أعمدة source/channel/client_ip/client_meta مباشرة.
     */
    private function order(string $source, string $channel, ?string $ip, array $meta): object
    {
        $id = DB::table('orders')->insertGetId([
            'order_number' => (string) random_int(100000, 999999), 'status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 2, 'total' => 12,
            'customer_name' => 'سالم علي', 'customer_email' => 'buyer@x.com', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW',
            'shipping_address' => json_encode(['country_name' => 'الكويت'], JSON_UNESCAPED_UNICODE),
            'source' => $source, 'channel' => $channel, 'client_ip' => $ip, 'client_meta' => json_encode($meta, JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $id, 'name_ar' => 'سماعة', 'sku' => 'S1', 'unit_price' => 10, 'qty' => 1, 'line_total' => 10]);

        return DB::table('orders')->find($id);
    }

    private function admin(string $role): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_user_agent_and_channels(): void
    {
        $p = UserAgent::parse(self::IPHONE_IG);
        $this->assertSame(['iOS', '17.2', 'instagram', 'mobile'], [$p['os'], $p['os_version'], $p['in_app'], $p['type']]);
        $this->assertSame('آيفون · iOS 17.2 · متصفح إنستغرام الداخلي', UserAgent::describe($p));
        $a = UserAgent::parse(self::ANDROID);
        $this->assertSame(['Android', '14', 'Chrome', '120', 'SM-S918B'], [$a['os'], $a['os_version'], $a['browser'], $a['browser_version'], $a['model']]);
        $this->assertSame('كمبيوتر · Windows 10/11 · Chrome 121', UserAgent::describe(UserAgent::parse(self::WIN)));

        foreach (['www.google.com.kw' => 'google', 'www.tiktok.com' => 'tiktok', 'l.instagram.com' => 'instagram', 'lm.facebook.com' => 'facebook',
            'wa.me' => 'whatsapp', 'web.whatsapp.com' => 'whatsapp', 't.co' => 'x', 'snapchat.com' => 'snapchat', 'example.org' => 'referral'] as $host => $ch) {
            $this->assertSame($ch, TrafficSource::channelOfHost($host), $host);
        }
    }

    public function test_web_order_origin_in_admin(): void
    {
        // طلب قديم من الموقع: دخل من إعلان تيك توك (utm) بجوال أندرويد
        $o = $this->order('web', 'tiktok', '93.184.216.34', [
            'platform' => 'web', 'ua' => self::ANDROID, 'lang' => 'ar-KW,ar;q=0.9', 'device' => UserAgent::parse(self::ANDROID),
            'source' => ['ch' => 'tiktok', 'utm' => ['source' => 'tiktok', 'medium' => 'paid', 'campaign' => 'winter']],
        ]);

        // صفحة الطلب في اللوحة: المالك يرى كل التفاصيل
        $this->actingAs($this->admin('owner'), 'admin');
        $g = $this->getJson("/api/admin/orders/{$o->id}")->assertOk()->json('order.origin');
        $this->assertSame('الموقع', $g['platform_label']);
        $this->assertSame('تيك توك', $g['channel_label']);
        $this->assertSame('winter', $g['utm']['campaign']);
        $this->assertSame('93.184.216.34', $g['ip']);
        $this->assertStringContainsString('Android 14', $g['device']);
        $this->assertSame('ar-KW,ar;q=0.9', $g['lang']);
        // الفلتر والبحث بالـ IP
        $this->getJson('/api/admin/orders?channel=tiktok')->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.channel_label', 'تيك توك')
            ->assertJsonPath('channels.0.code', 'tiktok');
        $this->getJson('/api/admin/orders?channel=google')->assertJsonCount(0, 'orders');
        $this->getJson('/api/admin/orders?q=93.184.216.34')->assertJsonCount(1, 'orders');

        // الموظف: المنصة والقناة فقط بدون IP والجهاز
        $this->actingAs($this->admin('staff'), 'admin');
        $s = $this->getJson("/api/admin/orders/{$o->id}")->assertOk()->json('order.origin');
        $this->assertSame('تيك توك', $s['channel_label']);
        $this->assertArrayNotHasKey('ip', $s);
        $this->assertArrayNotHasKey('ua', $s);
    }

    public function test_app_order_platform(): void
    {
        $o = $this->order('ios', 'app', '1.2.3.4', ['platform' => 'ios', 'ua' => 'Dart/3.5 (dart:io)', 'app' => ['version' => '0.11.0', 'model' => 'iPhone15,2']]);
        $this->actingAs($this->admin('owner'), 'admin');
        $this->getJson("/api/admin/orders/{$o->id}")->assertJsonPath('order.origin.platform_label', 'تطبيق آيفون')
            ->assertJsonPath('order.origin.app.version', '0.11.0')->assertJsonPath('order.origin.app.model', 'iPhone15,2');
        $this->getJson('/api/admin/orders?channel=ios')->assertJsonCount(1, 'orders');
        $this->getJson('/api/admin/orders?channel=android')->assertJsonCount(0, 'orders');
    }
}
