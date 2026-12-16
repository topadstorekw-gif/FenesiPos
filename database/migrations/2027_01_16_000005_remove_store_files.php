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

    /** داخل مجلد public (على السيرفر: public_html) — يشمل شاشات تصميم المتجر في اللوحة وصور معاينتها */
    private const PUBLIC = [
        'css/dark.css',
        'css/links-dark.css',
        'css/links.css',
        'css/style.css',
        'css/super-product.css',
        'images/au/banner.webp',
        'images/au/classic.webp',
        'images/au/full.webp',
        'images/au/line.webp',
        'images/au/sheet.webp',
        'images/au/split.webp',
        'images/au/top.webp',
        'images/bs/classic.webp',
        'images/bs/colors.webp',
        'images/bs/dark.webp',
        'images/bs/glass.webp',
        'images/bs/gradient.webp',
        'images/bs/light.webp',
        'images/bs/minimal.webp',
        'images/bs/neon.webp',
        'images/bs/retro.webp',
        'images/bs/tiles.webp',
        'images/bs/wave.webp',
        'images/ck/cards.webp',
        'images/ck/classic.webp',
        'images/ck/grid.webp',
        'images/ck/line.webp',
        'images/ck/single.webp',
        'images/ck/split.webp',
        'images/ck/steps.webp',
        'images/ct/band.webp',
        'images/ct/cards.webp',
        'images/ct/classic.webp',
        'images/ct/compact.webp',
        'images/ct/grid.webp',
        'images/ct/receipt.webp',
        'images/ct/stack.webp',
        'images/dr/chips.webp',
        'images/dr/circles.webp',
        'images/dr/classic.webp',
        'images/dr/full.webp',
        'images/dr/list.webp',
        'images/dr/sheet.webp',
        'images/dr/tiles.webp',
        'images/fs/black.webp',
        'images/fs/boxed.webp',
        'images/fs/card.webp',
        'images/fs/center.webp',
        'images/fs/classic.webp',
        'images/fs/gradient.webp',
        'images/fs/light.webp',
        'images/fs/minimal.webp',
        'images/fs/orange.webp',
        'images/fs/split.webp',
        'images/fs/wave.webp',
        'images/hd/center.webp',
        'images/hd/classic.webp',
        'images/hd/float.webp',
        'images/hd/light.webp',
        'images/hd/mirror.webp',
        'images/hd/orange.webp',
        'images/hd/search.webp',
        'images/mc/classic.webp',
        'images/mc/float.webp',
        'images/mc/full.webp',
        'images/mc/modal.webp',
        'images/mc/right.webp',
        'images/mc/sheet.webp',
        'images/mc/tiles.webp',
        'images/nb/bubble.webp',
        'images/nb/cart.webp',
        'images/nb/center.webp',
        'images/nb/classic.webp',
        'images/nb/float.webp',
        'images/nb/icons.webp',
        'images/nb/tiles.webp',
        'images/pp/card.webp',
        'images/pp/center.webp',
        'images/pp/classic.webp',
        'images/pp/clean.webp',
        'images/pp/dark.webp',
        'images/pp/wide.webp',
        'images/ps/band.webp',
        'images/ps/circle.webp',
        'images/ps/classic.webp',
        'images/ps/clean.webp',
        'images/ps/dark.webp',
        'images/ps/fab.webp',
        'images/ps/line.webp',
        'images/ps/mini.webp',
        'images/ps/navy.webp',
        'images/ps/orange.webp',
        'images/ps/ovbtn.webp',
        'images/ps/overlay.webp',
        'images/ps/pastel.webp',
        'images/ps/polaroid.webp',
        'images/ps/price.webp',
        'images/ps/row.webp',
        'images/ps/shelf.webp',
        'images/ps/sticker.webp',
        'images/ps/tag.webp',
        'images/ps/tall.webp',
        'images/ps/top.webp',
        'js/account.js',
        'js/add-to-cart.js',
        'js/brands-page.js',
        'js/cart-page.js',
        'js/cart.js',
        'js/category-page.js',
        'js/checkout.js',
        'js/dashboard-bio.js',
        'js/dashboard-home.js',
        'js/dashboard-pages.js',
        'js/dashboard-product-page.js',
        'js/dashboard-slider.js',
        'js/dashboard-super.js',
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
        'js/super-product.js',
        'js/track.js',
        'super-preview.html',
    ];

    /** مجلدات صور معاينة أشكال المتجر (الصور نفسها في PUBLIC؛ ac و an و acat باقية لصفحة «التطبيق: تحكم وإحصاءات») */
    private const IMAGE_DIRS = ['au', 'bs', 'ck', 'ct', 'dr', 'fs', 'hd', 'mc', 'nb', 'pp', 'ps'];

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
        foreach (self::IMAGE_DIRS as $d) {
            @rmdir(public_path('images/'.$d));   // تُحذف فقط إن صارت فارغة
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    public function down(): void
    {
        // لا رجوع تلقائي: الملفات المحذوفة موجودة في سجل المشروع على GitHub
    }
};
