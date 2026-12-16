<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** أشكال نافذة الدخول، صفحة السلة، إتمام الطلب، السلة الجانبية (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): حفظ وتحقق اللوحة (صفحات المتجر حُذفت) */
class CartAuthStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_cart_checkout_minicart_styles(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        foreach ([Site::AUTH_STYLES, Site::CART_STYLES, Site::CHECKOUT_STYLES, Site::MINICART_STYLES] as $list) {
            $this->assertCount(7, $list);
            $this->assertSame('classic', $list[0]);
        }
        $this->getJson('/api/admin/appearance')->assertOk()
            ->assertJsonPath('appearance.auth_style', 'classic')->assertJsonPath('appearance.cart_style', 'classic')
            ->assertJsonPath('appearance.checkout_style', 'classic')->assertJsonPath('appearance.minicart_style', 'classic');
        foreach (['auth_style' => 'شكل نافذة الدخول غير معروف.', 'cart_style' => 'شكل صفحة السلة غير معروف.', 'checkout_style' => 'شكل صفحة إتمام الطلب غير معروف.', 'minicart_style' => 'شكل السلة الجانبية غير معروف.'] as $k => $msg) {
            $this->putJson('/api/admin/appearance', [$k => 'bad'])->assertStatus(422)->assertJsonPath("error.fields.$k.0", $msg);
        }
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'tiles'])->assertOk();
        $this->putJson('/api/admin/appearance', ['auth_style' => 'banner'])->assertOk()->assertJsonPath('message', 'تم حفظ الشكل.')
            ->assertJsonPath('appearance.auth_style', 'banner')->assertJsonPath('appearance.drawer_style', 'tiles');
        $this->putJson('/api/admin/appearance', ['cart_style' => 'receipt', 'checkout_style' => 'split', 'minicart_style' => 'float'])->assertOk()
            ->assertJsonPath('appearance.auth_style', 'banner')->assertJsonPath('appearance.cart_style', 'receipt')
            ->assertJsonPath('appearance.checkout_style', 'split')->assertJsonPath('appearance.minicart_style', 'float');

        $this->putJson('/api/admin/appearance', ['auth_style' => 'classic', 'cart_style' => 'classic', 'checkout_style' => 'classic', 'minicart_style' => 'classic'])->assertOk()
            ->assertJsonPath('appearance.auth_style', 'classic')->assertJsonPath('appearance.minicart_style', 'classic');
    }
}
