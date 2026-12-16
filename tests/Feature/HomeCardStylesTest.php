<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بطاقات الأقسام: اختيار شكل البطاقات من لوحة التحكم (config.style) — الحفظ والتحقق من اللوحة وتطبيق الإدارة (/api/home حُذف مع المتجر) */
class HomeCardStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $cat = DB::table('categories')->insertGetId(['slug' => 'phones', 'name_ar' => 'هواتف', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->postJson('/api/admin/home-sections', ['type' => 'categories', 'title' => 'بطاقات'])->assertCreated()
            ->assertJsonPath('section.style', 'classic')->json('section.id');
        $cards = [['title' => 'الهواتف', 'category_ids' => [$cat]]];

        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards, 'style' => 'neon'])->assertStatus(422)
            ->assertJsonPath('error.fields.style.0', 'شكل البطاقات غير معروف.');
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards, 'style' => 'circles'])->assertOk()->assertJsonPath('section.style', 'circles');
        $sec = collect($this->getJson('/api/admin/home-sections')->assertOk()->json('sections'))->firstWhere('id', $id);
        $this->assertSame('circles', $sec['style']);
        $this->assertSame('الهواتف', $sec['cards'][0]['title']);

        // حفظ البطاقات بدون style يبقي الشكل السابق
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards])->assertOk()->assertJsonPath('section.style', 'circles');
    }
}
