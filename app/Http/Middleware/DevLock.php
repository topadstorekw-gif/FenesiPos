<?php

namespace App\Http\Middleware;

use App\Services\DevLocks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يمنع واجهات أقسام اللوحة التي قفلها المطوّر (App\Services\DevLocks) — للجميع عدا حساب المطوّر.
 * على /api/admin/* و /api/mobile/admin/*
 */
class DevLock
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');
        if (! DevLocks::isDeveloper($admin) && preg_match('#^api/(?:mobile/)?admin/(.+)$#', $request->path(), $m)) {
            $key = DevLocks::blockedBy($m[1]);
            if ($key !== null) {
                return response()->json(['error' => ['message' => 'هذه الخاصية غير مفعّلة في نسختك.', 'code' => 'dev_locked', 'section' => $key]], 403);
            }
        }

        return $next($request);
    }
}
