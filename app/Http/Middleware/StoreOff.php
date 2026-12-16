<?php

namespace App\Http\Middleware;

use App\Services\AdminGate;
use App\Services\DevLocks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * واجهة المتجر متوقفة بالكامل (المطوّر قفل «site» — النسخة نقطة بيع فقط):
 * كل صفحات المتجر وواجهاته العامة تتوقف للجميع، ويبقى فقط:
 * لوحة التحكم وصفحة الدخول وواجهات الإدارة، إيصالات نقطة البيع /r/ وأوامر الشراء /po/، وفحص السيرفر.
 * صفحة المتجر ← المدير المسجّل يروح للوحة، وغيره لصفحة الدخول /admin (أو «غير موجودة» إذا الرابط سري).
 */
class StoreOff
{
    /** واجهات /api المسموحة (اللوحة تستخدم site و settings/public و categories و brands للقراءة فقط) */
    private const API = ['admin', 'csrf', 'health', 'site', 'settings/public', 'categories', 'brands'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! DevLocks::siteOff() || $this->allowed($request)) {
            return $next($request);
        }
        $path = trim($request->path(), '/');
        if ($path === 'api' || str_starts_with($path, 'api/')) {
            return response()->json(['error' => ['message' => 'المتجر الإلكتروني متوقف في هذه النسخة.', 'code' => 'store_off']], 404);
        }
        if ($path === 'robots.txt') {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            if (auth('admin')->check()) {
                return redirect('/dashboard');
            }
            if (! AdminGate::isSecret()) {
                return redirect('/'.AdminGate::DEFAULT);
            }
        }

        return response('<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><meta name="viewport" content="width=device-width, initial-scale=1"><title>404</title><body style="font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:90vh;color:#555"><p>الصفحة غير موجودة.</p></body></html>',
            404, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }

    private function allowed(Request $request): bool
    {
        $path = trim($request->path(), '/');
        if ($path === 'dashboard' || $path === 'systempos' || preg_match('#^(r|po)/[a-z0-9]{24}(/pdf)?$#', $path)) {
            return true;
        }
        if (str_starts_with($path, 'api/')) {
            $rest = substr($path, 4);
            foreach (self::API as $p) {
                if ($rest === $p || str_starts_with($rest, $p.'/')) {
                    // categories/brands: القوائم فقط (لا صفحات القسم/العلامة)
                    return ! in_array($p, ['categories', 'brands'], true) || $rest === $p;
                }
            }

            return false;
        }

        // صفحة دخول اللوحة (/admin أو الرابط السري)
        return $path !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{4,63}$/', $path) && AdminGate::check($path);
    }
}
