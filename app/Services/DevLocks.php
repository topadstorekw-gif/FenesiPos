<?php

namespace App\Services;

use App\Models\Admin;
use App\Support\Has;

/**
 * أقسام لوحة التحكم التي يقفلها المطوّر (صفحة «المطوّر» — حساب admins.is_developer فقط).
 * المقفل يختفي من لوحة المالك والمديرين والموظفين، والمطوّر يراه دائماً.
 * الحفظ في Settings «dev_locks» = {locked: [مفاتيح]}.
 *
 * المنع من السيرفر (Middleware DevLock) للأقسام التي لها واجهات خاصة بها فقط (API)،
 * أما الأقسام التي تشارك واجهاتها مع صفحات أخرى (المنتجات، الأقسام، الوسائط…) فتُخفى من اللوحة فقط
 * حتى لا تتعطل الصفحات المفتوحة.
 */
class DevLocks
{
    /** أقسام القائمة الجانبية: المفتاح = data-v في dashboard.html */
    public const SECTIONS = [
        'site' => 'واجهة المتجر للزوار (الموقع كامل: الصفحات والسلة والطلبات)',
        'orders' => 'الطلبات',
        'returns' => 'الإرجاع والاستبدال',
        'products' => 'المنتجات',
        'pos' => 'نقطة البيع والمخزون (كاملة)',
        'categories' => 'الأقسام',
        'storefront' => 'واجهة المتجر (والبنرات والسلايدر)',
        'brands' => 'العلامات التجارية',
        'media' => 'الوسائط',
        'customers' => 'العملاء',
        'reviews' => 'التقييمات',
        'questions' => 'أسئلة المنتجات',
        'tracking' => 'تتبع النشاط',
        'coupons' => 'الكوبونات والعروض',
        'apppush' => 'إشعارات التطبيق',
        'appmanage' => 'التطبيق: تحكم وإحصاءات',
        'bio' => 'صفحة Bio',
        'payments' => 'بوابات الدفع',
        'pages' => 'الصفحات والفوتر',
        'seo' => 'SEO ومحركات البحث',
        'notifications' => 'الإشعارات (واتساب والبريد)',
        'backups' => 'النسخ الاحتياطي',
        'changelog' => 'التحديثات (وزر «حدّث المتجر»)',
        'settings' => 'الإعدادات (والشحن والدول)',
    ];

    /** صفحات نقطة البيع: المفتاح pos:<data-pos> */
    public const POS_PAGES = [
        'pos:sell' => 'البيع',
        'pos:sales' => 'فواتير المحل',
        'pos:customers' => 'عملاء المحل والآجل',
        'pos:expenses' => 'المصاريف',
        'pos:used' => 'الأجهزة المستعملة',
        'pos:purchases' => 'المشتريات',
        'pos:suppliers' => 'الموردين',
        'pos:serials' => 'السيريال والضمان',
        'pos:movements' => 'حركة المخزون',
        'pos:labels' => 'ملصقات الباركود',
        'pos:settings' => 'إعدادات نقطة البيع',
        'pos:reports' => 'تقارير الشركة',
    ];

    /** واجهات admin/<أول جزء> الممنوعة من السيرفر لكل قسم (الواجهات الخاصة به فقط) */
    private const API = [
        'returns' => ['returns', 'returns-settings'],
        'pos' => ['systempos'],
        'reviews' => ['reviews'],
        'questions' => ['questions'],
        'tracking' => ['activity', 'ip-blocks'],
        'coupons' => ['coupons'],
        'apppush' => ['app-push'],
        'appmanage' => ['app-manage'],
        'bio' => ['bio'],
        'payments' => ['payments'],
        'seo' => ['seo'],
        'notifications' => ['notifications'],
        'backups' => ['backups'],
        'changelog' => ['updater'],
    ];

    /** واجهات admin/systempos/<جزء> لكل صفحة نقطة بيع (الخاصة بها فقط؛ البيع وفواتير المحل يشتركان في sales فلا تُمنع) */
    private const POS_API = [
        'pos:expenses' => ['expenses', 'expense-categories'],
        'pos:used' => ['used'],
        'pos:purchases' => ['purchases'],
        'pos:suppliers' => ['suppliers'],
        'pos:serials' => ['serials'],
        'pos:labels' => ['labels'],
        'pos:reports' => ['reports'],
    ];

    public static function all(): array
    {
        return self::SECTIONS + self::POS_PAGES;
    }

    /** المفاتيح المقفلة حالياً (المعروفة فقط) */
    public static function locked(): array
    {
        if (! Has::table('settings')) {
            return [];
        }
        $list = (array) (app(Settings::class)->get('dev_locks')['locked'] ?? []);

        return array_values(array_intersect(array_keys(self::all()), $list));
    }

    public static function save(array $keys): array
    {
        $keys = array_values(array_intersect(array_keys(self::all()), array_map('strval', $keys)));
        app(Settings::class)->set('dev_locks', ['locked' => $keys]);

        return $keys;
    }

    /** واجهة المتجر متوقفة؟ (النسخة نقطة بيع فقط) — Middleware StoreOff، ويشمل المطوّر */
    public static function siteOff(): bool
    {
        return in_array('site', self::locked(), true);
    }

    public static function isDeveloper(?Admin $admin): bool
    {
        return $admin !== null && Has::column('admins', 'is_developer') && (bool) $admin->is_developer;
    }

    /**
     * هل مسار واجهة الإدارة (بعد admin/) مقفل؟ يرجع مفتاح القسم أو null
     * مثال: 'reviews/5/reply' ← 'reviews'، 'systempos/purchases' ← 'pos' أو 'pos:purchases'
     */
    public static function blockedBy(string $path): ?string
    {
        $locked = self::locked();
        if (! $locked) {
            return null;
        }
        $parts = explode('/', trim($path, '/'));
        $first = $parts[0] ?? '';
        foreach (self::API as $key => $prefixes) {
            if (in_array($key, $locked, true) && in_array($first, $prefixes, true)) {
                return $key;
            }
        }
        if ($first === 'systempos') {
            $second = $parts[1] ?? '';
            foreach (self::POS_API as $key => $prefixes) {
                if (in_array($key, $locked, true) && in_array($second, $prefixes, true)) {
                    return $key;
                }
            }
        }

        return null;
    }
}
