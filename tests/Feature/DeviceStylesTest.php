<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الأشكال حسب الجهاز (ديسكتوب/تابلت/هاتف): appearance.per_device + PUT admin/appearance {…_style, devices} (حفظ وتحقق اللوحة وتطبيق الإدارة؛ صفحات المتجر حُذفت) */
class DeviceStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_styles_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');

        // بدون devices = كل الأجهزة (السلوك القديم)
        $this->putJson('/api/admin/appearance', ['header_style' => 'light'])->assertOk()
            ->assertJsonPath('appearance.per_device.header_style', ['d' => 'light', 't' => 'light', 'm' => 'light']);

        // الهاتف فقط
        $this->putJson('/api/admin/appearance', ['header_style' => 'float', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('appearance.header_style', 'light')
            ->assertJsonPath('appearance.per_device.header_style', ['d' => 'light', 't' => 'light', 'm' => 'float']);
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'tiles', 'devices' => ['t', 'm']])->assertOk();
        $this->putJson('/api/admin/appearance', ['auth_style' => 'sheet', 'devices' => ['m']])->assertOk();
        $this->putJson('/api/admin/appearance', ['minicart_style' => 'right', 'devices' => ['d']])->assertOk();
        $this->putJson('/api/admin/appearance', ['cart_style' => 'receipt', 'devices' => ['t']])->assertOk();
        $this->putJson('/api/admin/appearance', ['checkout_style' => 'split', 'devices' => ['d', 't']])->assertOk()
            ->assertJsonPath('appearance.per_device.auth_style.m', 'sheet')->assertJsonPath('appearance.per_device.auth_style.d', 'classic');
        // الحفظ الآخر لا يغيّر غيره
        $this->putJson('/api/admin/appearance', ['dark_mode' => true])->assertOk()->assertJsonPath('appearance.per_device.header_style.m', 'float');
        $this->getJson('/api/admin/appearance')->assertJsonPath('appearance.per_device.cart_style', ['d' => 'classic', 't' => 'receipt', 'm' => 'classic']);

        $this->putJson('/api/admin/appearance', ['header_style' => 'center', 'devices' => []])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['header_style' => 'center', 'devices' => ['x']])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['devices' => ['m']])->assertStatus(422);
        $this->getJson('/api/admin/appearance')->assertJsonPath('appearance.per_device.header_style', ['d' => 'light', 't' => 'light', 'm' => 'float'])
            ->assertJsonPath('appearance.per_device.drawer_style', ['d' => 'classic', 't' => 'tiles', 'm' => 'tiles'])
            ->assertJsonPath('appearance.per_device.minicart_style.d', 'right')
            ->assertJsonPath('appearance.per_device.checkout_style', ['d' => 'split', 't' => 'split', 'm' => 'classic']);

        $this->assertSame('receipt', Site::styleFor('cart_style', 't'));
    }

    public function test_product_page_style_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->putJson('/api/admin/appearance', ['product_style' => 'dark'])->assertOk();
        $this->putJson('/api/admin/appearance', ['product_style' => 'wide', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('appearance.product_style', 'dark')->assertJsonPath('message', 'تم حفظ تصميم صفحة المنتج.')
            ->assertJsonPath('appearance.per_device.product_style', ['d' => 'dark', 't' => 'dark', 'm' => 'wide']);
        $this->putJson('/api/admin/appearance', ['product_style' => 'center', 'devices' => ['t']])->assertOk();
        $this->getJson('/api/admin/appearance')->assertJsonPath('appearance.per_device.product_style', ['d' => 'dark', 't' => 'center', 'm' => 'wide']);
        $this->assertSame('wide', Site::styleFor('product_style', 'm'));
        $this->assertSame('center', Site::styleFor('product_style', 't'));
        $this->assertSame('dark', Site::styleFor('product_style', 'd'));
        $this->assertSame('classic', Site::styleFor('cart_style', 'd'));
    }

    public function test_footer_style_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['show_quick' => true, 'show_payments' => true];
        $this->putJson('/api/admin/footer', $base + ['style' => 'black'])->assertOk()->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'black', 'm' => 'black']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'orange', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('footer.style', 'black')->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'black', 'm' => 'orange']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave', 'devices' => ['t']])->assertOk();
        // حفظ الفوتر بدون style لا يغيّر أشكال الأجهزة
        $this->putJson('/api/admin/footer', $base + ['about' => 'نبذة'])->assertOk()->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'wave', 'm' => 'orange']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave', 'devices' => []])->assertStatus(422);
        $this->getJson('/api/admin/pages')->assertJsonPath('footer_devices.m', 'orange');
    }
}
