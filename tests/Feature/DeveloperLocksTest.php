<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة «المطوّر»: حساب المطوّر يقفل أقسام اللوحة (App\Services\DevLocks + Middleware DevLock) */
class DeveloperLocksTest extends TestCase
{
    use RefreshDatabase;

    private function admins(): array
    {
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $dev = Admin::create(['name' => 'D', 'email' => 'd@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $dev->is_developer = true;
        $dev->save();

        return [$owner, $dev];
    }

    public function test_only_developer_manages_locks(): void
    {
        [$owner, $dev] = $this->admins();

        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/developer')->assertForbidden();
        $this->putJson('/api/admin/developer', ['locked' => ['reviews']])->assertForbidden();
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('admin.developer', false)->assertJsonPath('locks', []);

        $this->actingAs($dev, 'admin');
        $this->getJson('/api/admin/auth/me')->assertJsonPath('admin.developer', true)->assertJsonPath('admin.role_ar', 'المطوّر');
        $r = $this->getJson('/api/admin/developer')->assertOk();
        $this->assertContains('pos', array_column($r->json('sections'), 'key'));
        $this->assertContains('pos:purchases', array_column($r->json('pos_pages'), 'key'));
        // المفاتيح غير المعروفة تُتجاهل
        $this->putJson('/api/admin/developer', ['locked' => ['reviews', 'pos:purchases', 'home', 'xxx']])->assertOk()
            ->assertJsonPath('locked', ['reviews', 'pos:purchases']);
        $this->putJson('/api/admin/developer', [])->assertStatus(422);
    }

    public function test_locked_sections_are_blocked_for_everyone_but_developer(): void
    {
        [$owner, $dev] = $this->admins();
        $this->actingAs($dev, 'admin');
        $this->putJson('/api/admin/developer', ['locked' => ['reviews', 'pos:purchases', 'products']])->assertOk();

        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/auth/me')->assertJsonPath('locks', ['products', 'reviews', 'pos:purchases']);
        $this->getJson('/api/admin/reviews')->assertForbidden()->assertJsonPath('error.code', 'dev_locked')->assertJsonPath('error.section', 'reviews');
        $this->getJson('/api/admin/systempos/purchases')->assertForbidden()->assertJsonPath('error.code', 'dev_locked');
        // المنتجات واجهاتها مشتركة مع صفحات أخرى ← تُخفى من اللوحة فقط
        $this->getJson('/api/admin/products')->assertOk();
        $this->getJson('/api/admin/coupons')->assertOk();

        $this->actingAs($dev, 'admin');
        $this->getJson('/api/admin/reviews')->assertOk();
        $this->getJson('/api/admin/systempos/purchases')->assertOk();

        // قفل نقطة البيع كاملة
        $this->putJson('/api/admin/developer', ['locked' => ['pos']])->assertOk();
        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/systempos/sales')->assertForbidden();
        $this->getJson('/api/admin/reviews')->assertOk();
    }

    public function test_artisan_command_creates_developer(): void
    {
        $this->artisan('fenesipos:developer', ['username' => 'devfp', '--email' => 'dev@x.com'])
            ->expectsQuestion('كلمة المرور (10 أحرف على الأقل)', 'secret-pass-123')
            ->expectsQuestion('أعد كتابة كلمة المرور', 'secret-pass-123')
            ->assertExitCode(0);
        $a = Admin::where('username', 'devfp')->firstOrFail();
        $this->assertTrue($a->is_developer);
        $this->assertSame('owner', $a->role);
        $this->assertTrue(password_verify('secret-pass-123', $a->password));

        $this->artisan('fenesipos:developer', ['username' => 'other'])->assertExitCode(1);   // بدون بريد
    }
}
