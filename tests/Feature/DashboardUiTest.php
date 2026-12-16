<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الإعدادات ← عام ← «تصميم الواجهة»: 1 القائمة الجانبية (classic) أو 2 أيقونات نقطة البيع (pos) — Settings dashboard.layout */
class DashboardUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_switches_dashboard_layout_and_me_returns_it(): void
    {
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $staff = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);

        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('ui', 'classic');
        $this->getJson('/api/admin/dashboard-ui')->assertOk()->assertJsonPath('layout', 'classic')->assertJsonPath('layouts', ['classic', 'pos']);
        $this->putJson('/api/admin/dashboard-ui', ['layout' => 'grid'])->assertStatus(422);
        $this->putJson('/api/admin/dashboard-ui', ['layout' => 'pos'])->assertOk()->assertJsonPath('layout', 'pos');
        $this->getJson('/api/admin/auth/me')->assertJsonPath('ui', 'pos');

        // الموظف يرى التصميم ولا يغيّره
        $this->actingAs($staff, 'admin');
        $this->getJson('/api/admin/auth/me')->assertJsonPath('ui', 'pos');
        $this->putJson('/api/admin/dashboard-ui', ['layout' => 'classic'])->assertForbidden();
        $this->getJson('/api/admin/dashboard-ui')->assertJsonPath('layout', 'pos');
    }
}
