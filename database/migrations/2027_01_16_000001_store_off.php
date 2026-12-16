<?php

use App\Services\DevLocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * هذه النسخة نقطة بيع فقط: إيقاف واجهة المتجر للزوار (قفل المطوّر «site» — Middleware StoreOff).
 * يُرجعها المطوّر من صفحة «المطوّر» في اللوحة. (الاختبارات لا تتأثر)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests() || ! Schema::hasTable('settings')) {
            return;
        }
        DevLocks::save(array_merge(DevLocks::locked(), ['site']));
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DevLocks::save(array_diff(DevLocks::locked(), ['site']));
        }
    }
};
