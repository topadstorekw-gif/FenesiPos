<?php

use App\Http\Controllers\Admin\AuthController as AdminAuth;
use App\Http\Controllers\Admin\BrandController as AdminBrands;
use App\Http\Controllers\Admin\CategoryController as AdminCategories;
use App\Services\AdminGate;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * النسخة نقطة بيع فقط: صفحات وواجهات المتجر للعملاء حُذفت، وبقيت لوحة التحكم وإيصالات نقطة البيع.
 * هنا فقط مسارات الـ API، وكلها داخل مجموعة web لتعمل الجلسات وحماية CSRF.
 */

// واجهة المتجر محذوفة (النسخة نقطة بيع فقط): الرئيسية تروح للوحة التحكم (StoreOff يحوّل غير الداخل لصفحة الدخول)
Route::get('/', fn () => redirect('/dashboard'));
// نقطة البيع والمخزون أصبحت داخل لوحة التحكم (#pos)، والرابط القديم يحوّل لها. الواجهات في routes/systempos.php
Route::redirect('systempos', '/dashboard#pos/sell');
// إيصال نقطة البيع (رابط سري من QR الإيصال أو واتساب)
Route::get('r/{key}', [\App\Http\Controllers\Systempos\ReceiptController::class, 'show'])->where('key', '[a-z0-9]{24}')->middleware('throttle:60,1,receipt');
Route::get('r/{key}/pdf', [\App\Http\Controllers\Systempos\ReceiptController::class, 'pdf'])->where('key', '[a-z0-9]{24}')->middleware('throttle:30,1,receipt');
// أمر الشراء للمورد (رابط في رسالة الواتساب)
Route::get('po/{key}', [\App\Http\Controllers\Systempos\PurchaseController::class, 'shared'])->where('key', '[a-z0-9]{24}')->middleware('throttle:30,1,receipt');
Route::get('dashboard', fn () => response()->file(public_path('dashboard.html'), ['Cache-Control' => 'no-cache', 'X-Robots-Tag' => 'noindex, nofollow']));

// روابط بريد العملاء (يرسلها «العملاء» في اللوحة وتطبيق الإدارة — الأسماء مطلوبة لتوليد الرابط)
Route::get('account/verify/{id}', [\App\Http\Controllers\CustomerAuthController::class, 'verify'])->whereNumber('id')->name('customer.verify');
Route::get('account/reset/{id}', [\App\Http\Controllers\CustomerAuthController::class, 'resetLink'])->whereNumber('id')->name('customer.reset');

// المتجر متوقف: محركات البحث لا تفهرس شيئاً
Route::get('robots.txt', fn () => response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']));

Route::prefix('api')->group(function () {

    // فحص أن الموقع وقاعدة البيانات يعملان
    Route::get('health', function () {
        DB::select('SELECT 1');

        return ['ok' => true, 'time' => now()->toIso8601String()];
    });

    // يضع كوكي حماية CSRF قبل أول طلب POST من الواجهة
    Route::get('csrf', fn () => response()->noContent());

    // ===== دخول المدير =====
    Route::prefix('admin/auth')->group(function () {
        Route::middleware('throttle:admin-auth')->group(function () {
            Route::post('login', [AdminAuth::class, 'login']);
            Route::post('verify', [AdminAuth::class, 'verify']);
            Route::post('resend', [AdminAuth::class, 'resend']);
            Route::post('forgot', [AdminAuth::class, 'forgot']);
        });
        Route::post('logout', [AdminAuth::class, 'logout']);
        Route::get('me', [AdminAuth::class, 'me'])->middleware('auth:admin');
        // قفل اللوحة عند عدم الاستخدام (AdminLock): الحركة، القفل، الفتح برمز PIN
        Route::middleware('auth:admin')->group(function () {
            Route::post('ping', [AdminAuth::class, 'ping'])->middleware('throttle:60,1,admin-ping');
            Route::post('lock', [AdminAuth::class, 'lock']);
            Route::post('unlock', [AdminAuth::class, 'unlock'])->middleware('throttle:10,1,admin-unlock');
        });
    });

    // إعدادات المتجر العامة (يقرؤها المتجر: هل تسجيل الدخول وفتح الحسابات مفعّلان)
    // is_admin: المدير المسجّل يرى المتجر حتى لو كان مغلقاً للزوار
    Route::get('settings/public', fn (Settings $settings) => $settings->public() + ['is_admin' => auth('admin')->check()]);

    // شجرة أقسام المتجر الظاهرة (نافذة الأقسام في كل الصفحات)
    Route::get('categories', fn () => ['categories' => AdminCategories::publicTree()]);

    // اسم المتجر وشعاره والفوتر لكل الصفحات
    Route::get('site', fn () => response()->json(Site::data())->header('Cache-Control', 'public, max-age=60'));

    // العلامات التجارية الظاهرة (الصفحة الرئيسية وصفحة كل الشركات)
    Route::get('brands', fn () => ['brands' => AdminBrands::publicListWithCounts()]);

    // ===== لوحة التحكم (تتطلب دخول المدير) =====
    // AdminIdleLock: اللوحة المقفلة بعد عدم الاستخدام ترجع 423 حتى يُدخل رمز PIN (الويب فقط، لا تطبيق الآيفون)
    // DevLock: أقسام قفلها المطوّر (App\Services\DevLocks) ممنوعة للجميع عدا حساب المطوّر
    Route::prefix('admin')->middleware(['auth:admin', \App\Http\Middleware\AdminIdleLock::class, \App\Http\Middleware\DevLock::class, \App\Http\Middleware\CashierScope::class])->group(base_path('routes/admin.php'));

    // أي مسار API غير موجود
    // (مسارات تطبيق الآيفون /api/mobile/* في routes/mobile.php بدون جلسة أو CSRF)
    Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))
        ->where('any', '(?!mobile(/|$)).*');
});

// صفحة دخول لوحة التحكم: /admin أو الرابط السري الذي يختاره المالك (أي رابط آخر = الصفحة غير موجودة)
Route::get('{gate}', function (string $gate) {
    abort_unless(AdminGate::check($gate), 404);

    return response()->file(resource_path('pages/admin.html'), [
        'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
    ]);
})->where('gate', '[a-z0-9][a-z0-9_-]{4,63}');

// أي رابط قديم للمتجر (/p/… /c/… /cart …): StoreOff يحوّل المدير للوحة وغيره لصفحة الدخول
Route::fallback(fn () => abort(404));
