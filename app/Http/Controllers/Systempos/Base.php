<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Controllers\Controller;
use App\Services\Systempos\PosPerms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** أدوات مشتركة لواجهات نقطة البيع (SYSTEMPOS) */
abstract class Base extends Controller
{
    /** المالك والمدير يرون التكلفة والأرباح؛ الكاشير بالرمز PIN أو بحسابه: حسب صلاحية see_cost (يشغّلها المالك) */
    protected function seesCost(Request $request): bool
    {
        $u = $this->posUser($request);
        if ($u) {
            return PosPerms::has($u, 'see_cost');   // حتى لو كان الجهاز مسجلاً بحساب المالك
        }

        return in_array($request->user('admin')?->role, ['owner', 'manager'], true);
    }

    /** الكاشير الحالي (رمز PIN) إن وُجد */
    protected function posUser(Request $request): ?object
    {
        return $request->attributes->get('pos_user');
    }

    /** يستطيع الإلغاء وتجاوز الخصم/البيع بخسارة: مشرف/مدير بالـ PIN، أو حساب المالك/المدير بدون PIN، أو برمز مشرف */
    protected function supervisor(Request $request): bool
    {
        $u = $this->posUser($request);
        if ($u ? in_array($u->role, ['supervisor', 'manager'], true) : $this->seesCost($request)) {
            return true;
        }

        return $this->approver($request) !== null;
    }

    /**
     * صلاحية عملية (returns, void, discount, collect…) للكاشير الحالي، وإلا رمز مشرف/مدير (X-POS-Approve) عنده نفس الصلاحية.
     * بدون كاشير = المالك/المدير بحسابه (seesCost).
     */
    protected function can(Request $request, string $key): bool
    {
        $u = $this->posUser($request);
        if ($u ? PosPerms::has($u, $key) : $this->seesCost($request)) {
            return true;
        }
        $a = $this->approver($request);

        return $a !== null && PosPerms::has($a, $key);
    }

    /** 403 approval_required (الواجهة تطلب رمز المشرف وتعيد الطلب) */
    protected function needApproval(string $message): \Illuminate\Http\JsonResponse
    {
        return response()->json(['error' => ['message' => $message, 'code' => 'approval_required']], 403);
    }

    /**
     * موافقة المشرف على عملية واحدة: الرأس X-POS-Approve = رمز PIN لمشرف أو مدير نقطة البيع.
     * (خصم أكبر من المسموح للكاشير، سعر أقل من المسموح، مرتجع) — 5 رموز خاطئة = انتظار 15 دقيقة.
     */
    protected function approver(Request $request): ?object
    {
        if ($request->attributes->has('pos_approver')) {
            return $request->attributes->get('pos_approver');
        }
        $pin = (string) $request->header('X-POS-Approve', '');
        $found = null;
        if (preg_match('/^\d{4,6}$/', $pin)) {
            $tries = 'pos-pin-fail:'.$this->adminId($request);
            if (! \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($tries, 5)) {
                foreach (DB::table('pos_users')->where('is_active', true)->whereIn('role', ['supervisor', 'manager'])->get() as $p) {
                    if (\Illuminate\Support\Facades\Hash::check($pin, $p->pin_hash)) {
                        $found = $p;
                        break;
                    }
                }
                $found ? \Illuminate\Support\Facades\RateLimiter::clear($tries) : \Illuminate\Support\Facades\RateLimiter::hit($tries, 15 * 60);
            }
        }
        $request->attributes->set('pos_approver', $found);

        return $found;
    }

    /** سياق العملية لخدمة البيع */
    protected function ctx(Request $request): array
    {
        $reg = preg_replace('/[^\w\- ]/u', '', (string) ($request->header('X-POS-Register') ?: $request->input('register', 'main')));

        return ['admin_id' => $this->adminId($request), 'pos_user_id' => $this->posUser($request)?->id, 'supervisor' => $this->supervisor($request),
            'approved_by' => $this->approver($request)?->id,
            'can' => ['discount' => $this->can($request, 'discount'), 'returns' => $this->can($request, 'returns')],
            'register' => mb_substr($reg ?: 'main', 0, 60), 'ip' => $request->ip()];
    }

    protected function adminId(Request $request): ?int
    {
        return $request->user('admin')?->id;
    }

    protected function audit(Request $request, string $action, string $entity, ?int $id, array $details = []): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $this->adminId($request), 'action' => 'pos.'.$action, 'entity' => $entity, 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }

    protected static function money($v): float
    {
        return round((float) $v, 3);
    }

    /** تاريخ اليوم بتوقيت الكويت */
    protected static function today(): string
    {
        return now('Asia/Kuwait')->toDateString();
    }
}
