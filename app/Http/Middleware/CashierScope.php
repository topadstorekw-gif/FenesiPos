<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حساب الكاشير (admins.role = cashier): واجهات نقطة البيع فقط (admin/systempos/*)،
 * وداخلها يقيّده PosCashier بصفحات الكاشير (البيع والفواتير والعملاء). أي واجهة إدارة أخرى = 403.
 * نفس القاعدة للكاشير/المشرف بالرمز PIN على جهاز المالك (الرأس X-POS-User أو جلسة اللوحة)،
 * والجهاز المقفل بعد خروج كاشير = 423 حتى يُدخل رمز أو كلمة مرور المالك.
 */
class CashierScope
{
    public function handle(Request $request, Closure $next): Response
    {
        if (preg_match('#(^|/)admin/systempos(/|$)#', $request->path())) {
            return $next($request);
        }
        $admin = $request->user('admin');
        $pin = PosCashier::resolve($request);
        if ($admin?->role === 'cashier' || ($pin && $pin->role !== 'manager')) {
            $u = \App\Services\Systempos\PosPerms::user($request);
            $path = preg_replace('#^.*?admin/#', '', $request->path());
            // الطلبات والمنتجات حسب صلاحيات الكاشير (يشغّلها المالك)، وصفحة «حسابي» (auth) دائماً
            if ($u && \App\Services\Systempos\PosPerms::allowsAdmin($u, $path, $request->method())) {
                $request->attributes->set('pos_perm_ok', true);

                return $next($request);
            }
            $msg = $admin?->role === 'cashier' ? 'حساب الكاشير يستخدم نقطة البيع فقط.' : 'الكاشير يستخدم نقطة البيع فقط.';

            return response()->json(['error' => ['message' => $msg, 'code' => 'cashier_only']], 403);
        }
        if (! $pin && PosCashier::locked($request)) {
            return response()->json(['error' => ['message' => 'أدخل رمز الكاشير (PIN).', 'code' => 'pin_required']], 423);
        }

        return $next($request);
    }
}
