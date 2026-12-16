<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\DevLocks;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** النسخة نقطة بيع فقط: واجهة المتجر متوقفة دائماً (Middleware StoreOff، DevLocks::siteOff() = true) ولا يوجد قفل «site» للتبديل */
class StoreOffTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_is_always_off_but_dashboard_and_admin_work(): void
    {
        $this->assertTrue(DevLocks::siteOff());

        // الزائر: صفحات المتجر ← صفحة الدخول، والواجهات العامة متوقفة
        foreach (['/', '/p/x', '/cart', '/links', '/checkout', '/track', '/sitemap.xml'] as $url) {
            $this->get($url)->assertRedirect('/admin');
        }
        $this->getJson('/api/products/x')->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->postJson('/api/orders', [])->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->getJson('/api/home')->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->getJson('/api/categories/x')->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->getJson('/api/brands/x')->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->postJson('/api/app/devices', [])->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');

        // باقي: الدخول واللوحة وفحص السيرفر وقراءات اللوحة العامة
        $this->get('/admin')->assertOk();
        $this->get('/dashboard')->assertOk();
        $this->getJson('/api/health')->assertOk()->assertJsonPath('ok', true);
        $this->getJson('/api/site')->assertOk();
        $this->getJson('/api/settings/public')->assertOk();
        $this->getJson('/api/categories')->assertOk()->assertJsonStructure(['categories']);
        $this->getJson('/api/brands')->assertOk()->assertJsonStructure(['brands']);
        $this->get('/systempos')->assertRedirect('/dashboard#pos/sell');

        // رابط الدخول السري: الصفحات ← «غير موجودة» بدون كشف الرابط
        $s = app(Settings::class);
        $s->set('security', ['admin_path' => 'manage-secret123'] + (array) $s->get('security'));
        Settings::flushMemo();
        $this->get('/')->assertNotFound()->assertDontSee('manage-secret123');
        $this->get('/manage-secret123')->assertOk();
    }

    public function test_logged_in_admin_goes_to_dashboard(): void
    {
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        foreach (['/', '/p/x', '/cart', '/links'] as $url) {
            $this->get($url)->assertRedirect('/dashboard');
        }
        $this->getJson('/api/admin/products')->assertOk();
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('locks', []);
        // واجهات المتجر تبقى متوقفة حتى للمدير
        $this->getJson('/api/products/x')->assertNotFound()->assertJsonPath('error.code', 'store_off');

        // لا إشعارات مجدولة لتطبيق العملاء (المتجر متوقف)
        $this->assertSame(0, app(\App\Services\AppPush::class)->runDue());
    }

    public function test_no_site_lock_in_developer_page(): void
    {
        $dev = Admin::create(['name' => 'D', 'email' => 'd@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $dev->is_developer = true;
        $dev->save();
        $this->actingAs($dev, 'admin');

        $this->assertArrayNotHasKey('site', DevLocks::SECTIONS);
        $r = $this->getJson('/api/admin/developer')->assertOk();
        $this->assertNotContains('site', array_column($r->json('sections'), 'key'));
        // «site» مفتاح غير معروف: يُتجاهل، والمتجر يبقى متوقفاً
        $this->putJson('/api/admin/developer', ['locked' => ['site']])->assertOk()->assertJsonPath('locked', []);
        Settings::flushMemo();
        $this->assertTrue(DevLocks::siteOff());
        $this->get('/')->assertRedirect('/dashboard');
    }
}
