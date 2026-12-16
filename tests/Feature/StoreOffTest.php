<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\DevLocks;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** النسخة نقطة بيع فقط: قفل المطوّر «site» يوقف واجهة المتجر كاملة (Middleware StoreOff) */
class StoreOffTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_is_off_but_dashboard_and_admin_work(): void
    {
        $this->get('/')->assertOk();
        DevLocks::save(['site']);
        Settings::flushMemo();

        // الزائر: صفحات المتجر ← صفحة الدخول، والواجهات العامة متوقفة
        $this->get('/')->assertRedirect('/admin');
        $this->get('/cart')->assertRedirect('/admin');
        $this->get('/links')->assertRedirect('/admin');
        $this->get('/p/anything')->assertRedirect('/admin');
        $this->getJson('/api/home')->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->postJson('/api/orders', [])->assertNotFound()->assertJsonPath('error.code', 'store_off');
        $this->getJson('/api/products/x')->assertNotFound();
        $this->getJson('/api/categories/x')->assertNotFound();
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        $this->get('/sitemap.xml')->assertRedirect('/admin');

        // باقي: الدخول واللوحة وفحص السيرفر
        $this->get('/admin')->assertOk();
        $this->get('/dashboard')->assertOk();
        $this->getJson('/api/health')->assertOk();
        $this->getJson('/api/site')->assertOk();
        $this->getJson('/api/categories')->assertOk();

        // رابط الدخول السري: الصفحات ← «غير موجودة» بدون كشف الرابط
        $s = app(Settings::class);
        $s->set('security', ['admin_path' => 'manage-secret123'] + (array) $s->get('security'));
        Settings::flushMemo();
        $this->get('/')->assertNotFound()->assertDontSee('manage-secret123');
        $this->get('/manage-secret123')->assertOk();

        // المدير المسجّل ← اللوحة، وواجهات الإدارة شغالة
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $this->get('/')->assertRedirect('/dashboard');
        $this->getJson('/api/admin/products')->assertOk();
        $this->getJson('/api/admin/auth/me')->assertJsonPath('locks', ['site']);

        // لا إشعارات لتطبيق العملاء ولا تنبيهات توفر المنتج
        $this->assertSame(0, app(\App\Services\AppPush::class)->runDue());

        // المطوّر يرجّع المتجر
        DevLocks::save([]);
        Settings::flushMemo();
        $this->get('/')->assertOk();
    }
}
