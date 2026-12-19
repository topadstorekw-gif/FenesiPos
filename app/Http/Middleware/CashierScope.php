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
        if ($request->user('admin')?->role === 'cashier') {
            return response()->json(['error' => ['message' => 'حساب الكاشير يستخدم نقطة البيع فقط.', 'code' => 'cashier_only']], 403);
        }
        $pin = PosCashier::resolve($request);
        if ($pin && $pin->role !== 'manager') {
            return response()->json(['error' => ['message' => 'الكاشير يستخدم نقطة البيع فقط.', 'code' => 'cashier_only']], 403);
        }
        if (! $pin && PosCashier::locked($request)) {
            return response()->json(['error' => ['message' => 'أدخل رمز الكاشير (PIN).', 'code' => 'pin_required']], 423);
        }

        return $next($request);
    }
}
