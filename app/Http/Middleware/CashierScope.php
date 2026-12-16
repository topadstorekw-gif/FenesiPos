<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حساب الكاشير (admins.role = cashier): واجهات نقطة البيع فقط (admin/systempos/*)،
 * وداخلها يقيّده PosCashier بصفحات الكاشير (البيع والفواتير والعملاء). أي واجهة إدارة أخرى = 403.
 */
class CashierScope
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user('admin')?->role === 'cashier' && ! preg_match('#(^|/)admin/systempos(/|$)#', $request->path())) {
            return response()->json(['error' => ['message' => 'حساب الكاشير يستخدم نقطة البيع فقط.', 'code' => 'cashier_only']], 403);
        }

        return $next($request);
    }
}
