<?php

namespace App\Services\Systempos;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * صلاحيات كل كاشير (المالك يشغّلها ويوقفها من «الكاشيرية»): pos_users.perms JSON {key: bool}.
 * المفتاح غير المحفوظ = الافتراضي حسب الدور (كاشير / مشرف). «مدير» = كل الصلاحيات دائماً.
 * التطبيق: PosCashier (داخل نقطة البيع)، CashierScope + AdminRole (الطلبات والمنتجات في اللوحة)،
 * Base::can (المرتجع/الإلغاء/الخصم: بدون الصلاحية = رمز مشرف عنده نفس الصلاحية)، Base::seesCost (see_cost).
 */
class PosPerms
{
    /** المفتاح => [الاسم، المجموعة] بالترتيب الظاهر في النموذج */
    public const KEYS = [
        'view_sales' => ['رؤية فواتير المحل (المبيعات)', 'البيع'],
        'collect' => ['تحصيل الآجل والمستحقات', 'البيع'],
        'discount' => ['خصم بدون حد', 'البيع'],
        'returns' => ['المرتجع', 'البيع'],
        'void' => ['إلغاء فاتورة', 'البيع'],
        'see_cost' => ['رؤية التكلفة ورأس المال والأرباح', 'الأرقام'],
        'reports' => ['تقارير الشركة', 'الأرقام'],
        'view_orders' => ['رؤية الطلبات', 'الطلبات'],
        'manage_orders' => ['إدارة الطلبات (إضافة وتعديل والحالة)', 'الطلبات'],
        'products' => ['إضافة وتعديل المنتجات والمخزون', 'المخزون'],
        'purchases' => ['المشتريات والموردين', 'المخزون'],
        'used' => ['الأجهزة المستعملة', 'المخزون'],
        'expenses' => ['المصاريف', 'المصاريف'],
        'delete' => ['الحذف النهائي (فواتير، عملاء، مشتريات…)', 'خطيرة'],
    ];

    public static function defaults(string $role): array
    {
        $all = array_fill_keys(array_keys(self::KEYS), false);
        if ($role === 'manager') {
            return array_fill_keys(array_keys(self::KEYS), true);
        }
        $on = $role === 'supervisor'
            ? ['view_sales', 'collect', 'discount', 'returns', 'void', 'see_cost', 'reports', 'view_orders', 'products', 'purchases', 'used', 'expenses']
            : ['view_sales', 'collect'];
        if ($role === 'cashier' && (PosConfig::get()['pin']['cashier_returns'] ?? false)) {
            $on[] = 'returns';
        }

        return array_merge($all, array_fill_keys($on, true));
    }

    /** صلاحيات كاشير (صف pos_users) */
    public static function of(?object $u): array
    {
        if (! $u) {
            return array_fill_keys(array_keys(self::KEYS), true);
        }
        $d = self::defaults((string) $u->role);
        if ($u->role === 'manager') {
            return $d;
        }
        $saved = isset($u->perms) ? (json_decode((string) $u->perms, true) ?: []) : [];
        foreach ($saved as $k => $v) {
            if (array_key_exists($k, $d)) {
                $d[$k] = (bool) $v;
            }
        }

        return $d;
    }

    public static function has(?object $u, string $key): bool
    {
        return (bool) (self::of($u)[$key] ?? false);
    }

    /** الكاشير الحالي في الطلب: بالرمز PIN، أو حساب الكاشير الخاص (المربوط) — null = المالك/المدير بحسابه */
    public static function user(Request $request): ?object
    {
        if ($request->attributes->has('pos_user')) {
            return $request->attributes->get('pos_user');
        }
        $u = \App\Http\Middleware\PosCashier::resolve($request);
        $admin = $request->user('admin');
        if ($admin?->role === 'cashier' && \App\Support\Has::table('pos_users')) {
            $u = DB::table('pos_users')->where('admin_id', $admin->id)->where('is_active', true)->first();
        }

        return $u;
    }

    /** يُرسل للواجهة: [{key, label, group}] */
    public static function catalog(): array
    {
        return array_map(fn ($k, $v) => ['key' => $k, 'label' => $v[0], 'group' => $v[1]], array_keys(self::KEYS), self::KEYS);
    }

    /**
     * ماذا تحتاج واجهة نقطة البيع (المسار بعد systempos/) للكاشير غير «المدير»:
     * [] = مسموحة دائماً، ['manager'] = لمدير نقطة البيع فقط، وإلا قائمة صلاحيات كلها مطلوبة (و«a|b» = أي واحدة منهما).
     * التحصيل والمرتجع والإلغاء والخصم مسموحة هنا وتُفحص في الكنترولر (برمز مشرف عند عدم الصلاحية).
     */
    public static function need(string $path, string $method): array
    {
        $get = $method === 'GET';
        if (($method === 'DELETE' && ! str_starts_with($path, 'sales/held/')) || str_ends_with($path, 'bulk-delete') || str_ends_with($path, '/purge')) {
            return ['delete'];
        }
        if (preg_match('#^(settings|cashiers|activity)(/|$)#', $path)) {
            return ['manager'];
        }
        if ($path === 'boot' || preg_match('#^(pin|sell)(/|$)#', $path) || $path === 'products/lookup' || preg_match('#^search(/|$)#', $path)) {
            return [];
        }
        if (preg_match('#^sales(/|$)#', $path)) {
            if ($get && ($path === 'sales' || preg_match('#^sales/\d+$#', $path))) {
                return ['view_sales'];
            }

            return [];   // البيع، المعلّقة، المعاينة، الإيصال/واتساب، والتحصيل/المرتجع/الإلغاء (تُفحص في الكنترولر)
        }
        if (preg_match('#^customers(/|$)#', $path)) {
            return [];
        }
        if (preg_match('#^products/\d+/grid$#', $path) && $get) {
            return [];
        }
        if ($get && preg_match('#^products(/\d+)?$#', $path)) {
            return ['products|purchases'];   // اختيار المنتج في فاتورة الشراء
        }
        if (preg_match('#^(products|movements|serials|labels|barcode)(/|$)#', $path)) {
            return ['products'];
        }
        if (preg_match('#^(purchases|suppliers|payments)(/|$)#', $path)) {
            return ['purchases'];
        }
        if (preg_match('#^used(/|$)#', $path)) {
            return ['used'];
        }
        if (preg_match('#^(expenses|expense-categories)(/|$)#', $path)) {
            return ['expenses'];
        }
        if (preg_match('#^reports/(capital|stocktake)#', $path) || $path === 'inventory/value') {
            return ['reports', 'see_cost'];
        }
        if (preg_match('#^(reports|accounts)(/|$)#', $path)) {
            return ['reports'];
        }

        return ['manager'];
    }

    /** الكاشير $u يستطيع ما يحتاجه need() */
    public static function allows(?object $u, array $need): bool
    {
        if (! $u || $u->role === 'manager') {
            return true;
        }
        $p = self::of($u);
        foreach ($need as $n) {
            if ($n === 'manager') {
                return false;
            }
            $any = false;
            foreach (explode('|', $n) as $k) {
                $any = $any || ! empty($p[$k]);
            }
            if (! $any) {
                return false;
            }
        }

        return true;
    }

    /**
     * واجهات اللوحة خارج نقطة البيع (المسار بعد admin/) للكاشير: الطلبات والمنتجات والأقسام والعلامات والصور حسب صلاحياته.
     * true = مسموحة، false = لا.
     */
    public static function allowsAdmin(?object $u, string $path, string $method): bool
    {
        if (! $u || $u->role === 'manager') {
            return true;
        }
        $p = self::of($u);
        $get = $method === 'GET';
        if (preg_match('#^orders(/|$)#', $path)) {
            if ($method === 'DELETE') {
                return $p['manage_orders'] && $p['delete'];
            }

            return $get ? ($p['view_orders'] || $p['manage_orders']) : $p['manage_orders'];
        }
        if (preg_match('#^(products|categories|brands)(/|$)#', $path)) {
            if ($method === 'DELETE' || str_ends_with($path, '/bulk')) {
                return $p['products'] && $p['delete'];
            }

            return $p['products'] || ($get && $p['purchases']);
        }
        if (preg_match('#^media(/|$)#', $path)) {
            return $p['products'] || $p['used'] || $p['manage_orders'];
        }

        return false;
    }
}
