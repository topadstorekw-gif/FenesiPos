<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شكل الهيدر والشريط السفلي (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): appearance.header_style / nbar_style (حفظ وتحقق اللوحة؛ صفحات المتجر حُذفت) */
class HeaderNbarStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_and_nbar_styles(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->assertCount(7, Site::HEADER_STYLES);
        $this->assertCount(7, Site::NBAR_STYLES);
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.header_style', 'classic')->assertJsonPath('appearance.nbar_style', 'classic');
        $this->putJson('/api/admin/appearance', ['header_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.header_style.0', 'شكل الهيدر غير معروف.');
        $this->putJson('/api/admin/appearance', ['nbar_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.nbar_style.0', 'شكل الشريط السفلي غير معروف.');
        $this->putJson('/api/admin/appearance', ['product_style' => 'card'])->assertOk();
        $this->putJson('/api/admin/appearance', ['header_style' => 'float'])->assertOk()
            ->assertJsonPath('appearance.header_style', 'float')->assertJsonPath('appearance.nbar_style', 'classic')
            ->assertJsonPath('appearance.product_style', 'card')->assertJsonPath('message', 'تم حفظ الشكل.');
        $this->putJson('/api/admin/appearance', ['nbar_style' => 'center'])->assertOk()
            ->assertJsonPath('appearance.header_style', 'float')->assertJsonPath('appearance.nbar_style', 'center');

        // شكل نافذة الأقسام
        $this->assertCount(7, Site::DRAWER_STYLES);
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.drawer_style.0', 'شكل نافذة الأقسام غير معروف.');
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'chips'])->assertOk()->assertJsonPath('appearance.drawer_style', 'chips')->assertJsonPath('appearance.nbar_style', 'center');
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'classic'])->assertOk()->assertJsonPath('appearance.drawer_style', 'classic');

        // تغيير مفتاح آخر يبقيهما، والرجوع للأصلي يُحفظ
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.nbar_style', 'center');
        $this->putJson('/api/admin/appearance', ['header_style' => 'classic', 'nbar_style' => 'classic'])->assertOk()
            ->assertJsonPath('appearance.header_style', 'classic')->assertJsonPath('appearance.nbar_style', 'classic');
    }
}
