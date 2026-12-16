<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * النسخة نقطة بيع فقط: الرئيسية تحوّل الزائر لصفحة دخول لوحة التحكم.
     */
    public function test_home_redirects_to_admin_login(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
