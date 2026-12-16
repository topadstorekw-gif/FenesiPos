<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إصلاحات الفحص الأمني: خروج المدير الموقوف، IP الحقيقي خلف Cloudflare، رمز الكاشير، النسخة الاحتياطية (حالات المتجر والعملاء حُذفت مع المتجر) */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    public function test_deactivated_admin_is_logged_out_at_once(): void
    {
        $admin = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->postJson('/api/admin/auth/login', ['login' => 's@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk();
        $this->getJson('/api/admin/auth/me')->assertOk();
        $admin->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/auth/me')->assertUnauthorized();
    }

    public function test_login_limit_uses_real_ip_behind_cloudflare(): void
    {
        Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $cf = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])->withHeaders(['CF-Connecting-IP' => $ip]);
        for ($i = 0; $i < 5; $i++) {
            $cf('1.2.3.4')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'bad', 'gate' => 'admin']);
        }
        $cf('1.2.3.4')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertStatus(429);
        // زائر ثاني من نفس سيرفر Cloudflare غير متأثر
        $cf('5.6.7.8')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk();
        // الرأس من خارج Cloudflare يُتجاهل (لا تزوير)
        $this->withServerVariables(['REMOTE_ADDR' => '9.9.9.9'])->withHeaders(['CF-Connecting-IP' => '1.2.3.4'])
            ->postJson('/api/admin/auth/login', ['login' => 'x@x.com', 'password' => 'bad', 'gate' => 'admin'])->assertStatus(401);
    }

    public function test_pos_pin_locks_after_five_wrong(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $api = '/api/admin/systempos';
        $this->postJson($api.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'supervisor'])->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($api.'/pin/login', ['pin' => '9999'])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'رمز غير صحيح.');
        }
        $this->postJson($api.'/pin/login', ['pin' => '1234'])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'محاولات خاطئة كثيرة. حاول بعد 15 دقيقة.');
    }

    public function test_backup_key_and_env_injection_blocked(): void
    {
        $this->assertTrue(Backup::validKey('base64:'.base64_encode(random_bytes(32))));
        $this->assertFalse(Backup::validKey("base64:abc\nAPP_DEBUG=true"));
        $this->assertFalse(Backup::validKey('$1 hack'));
    }
}
