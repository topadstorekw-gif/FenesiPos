<?php

use Illuminate\Database\Migrations\Migration;

/**
 * تنظيف السيرفر: «حدّث المتجر» ينسخ الملفات الجديدة والمعدّلة فقط ولا يحذف القديمة،
 * فهذه الخطوة (تشتغل مع «تحديث الآن») تحذف ملفات واجهة المتجر التي حُذفت من المشروع (16 ديسمبر) — نقطة بيع فقط.
 * القائمة ثابتة وصريحة: لا مجلدات ولا أنماط، ولا شيء من نقطة البيع أو لوحة التحكم أو تطبيق الإدارة.
 * لا تعمل في الاختبارات، وتتجاهل أي ملف غير موجود.
 */
return new class extends Migration
{
    private const APP = [
        'app/Http/Controllers/AppDeviceController.php',
        'app/Http/Controllers/BioController.php',
        'app/Http/Controllers/CartDiscountController.php',
        'app/Http/Controllers/OrderActionsController.php',
        'app/Http/Controllers/OrderTrackController.php',
        'app/Http/Controllers/StockAlertController.php',
        'app/Http/Controllers/StoreCollectionController.php',
        'app/Http/Controllers/StoreHomeController.php',
        'app/Http/Controllers/StorePageController.php',
        'app/Http/Controllers/StoreReviewController.php',
        'app/Http/Controllers/TrackController.php',
        'app/Http/Middleware/CaptureSource.php',
        'app/Http/Middleware/StoreSeo.php',
        'app/Http/Middleware/TrackActivity.php',
        'app/Support/DarkCss.php',
        'resources/dark/dark-extra.css',
        'resources/dark/links-dark-extra.css',
        'resources/pages/account.html',
        'resources/pages/brands.html',
        'resources/pages/cart.html',
        'resources/pages/category.html',
        'resources/pages/checkout.html',
        'resources/pages/index.html',
        'resources/pages/links.html',
        'resources/pages/order.html',
        'resources/pages/page.html',
        'resources/pages/product.html',
        'resources/pages/search.html',
        'resources/pages/track.html',
    ];

    /** داخل مجلد public (على السيرفر: public_html) */
    private const PUBLIC = [
        'css/dark.css',
        'css/links-dark.css',
        'css/links.css',
        'css/style.css',
        'js/account.js',
        'js/add-to-cart.js',
        'js/brands-page.js',
        'js/cart-page.js',
        'js/cart.js',
        'js/category-page.js',
        'js/checkout.js',
        'js/home.js',
        'js/links.js',
        'js/main.js',
        'js/order-page.js',
        'js/product-page.js',
        'js/product-questions.js',
        'js/product-reviews.js',
        'js/products.js',
        'js/search-page.js',
        'js/search.js',
        'js/slider.js',
        'js/track.js',
    ];

    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }
        foreach ([[base_path(), self::APP], [public_path(), self::PUBLIC]] as [$root, $files]) {
            foreach ($files as $rel) {
                $f = $root.'/'.$rel;
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }
        @rmdir(resource_path('dark'));
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    public function down(): void
    {
        // لا رجوع تلقائي: الملفات المحذوفة موجودة في سجل المشروع على GitHub
    }
};
