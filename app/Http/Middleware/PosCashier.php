<?php

namespace App\Http\Middleware;

use App\Services\Systempos\Inventory;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\PosPerms;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * الكاشير بالرمز PIN (129، 130، 167، 204):
 * - الرأس X-POS-User = توكن جلسة الكاشير (من POST systempos/pin/login)
 * - الجلسة تنتهي بعد عدم الاستخدام (pin.idle_minutes) — الخروج التلقائي
 * - إذا كان «PIN إلزامي» مفعّلاً: كل الواجهات تحتاج كاشير (إلا boot و pin/*)
 * - الكاشير/المشرف: حسب صلاحياته (PosPerms::need) — المالك يشغّلها ويوقفها لكل كاشير
 */
class PosCashier
{
    private const OPEN = ['boot', 'pin/login', 'pin/status', 'pin/logout', 'pin/reset'];

    /** مفاتيح الجلسة (الويب): توكن الكاشير الحالي، وقفل بعد خروج كاشير (لا يرجع الجهاز لصلاحيات المالك بدون رمز أو كلمة مرور) */
    public const SESSION = 'pos_pin';

    public const SESSION_LOCK = 'pos_pin_lock';

    /**
     * الكاشير الحالي: من الرأس X-POS-User أو من جلسة اللوحة (الويب). الجلسة تمنع الكاشير من «حذف» الرأس ليصير مالكاً.
     * يُستخدم أيضاً في CashierScope خارج نقطة البيع. null = لا كاشير.
     */
    public static function resolve(Request $request): ?object
    {
        if ($request->attributes->has('pos_user_resolved')) {
            return $request->attributes->get('pos_user_resolved');
        }
        $user = null;
        $tokens = array_filter([(string) $request->header('X-POS-User', ''), $request->hasSession() ? (string) $request->session()->get(self::SESSION, '') : '']);
        if ($tokens && Inventory::complete()) {
            $idle = (int) PosConfig::get()['pin']['idle_minutes'];
            foreach (array_unique($tokens) as $token) {
                $s = DB::table('pos_sessions as s')->join('pos_users as u', 'u.id', '=', 's.pos_user_id')
                    ->where('s.token_hash', hash('sha256', $token))->where('u.is_active', true)->first(['s.id as sid', 's.last_seen_at', 'u.*']);
                if ($s && $idle > 0 && $s->last_seen_at && now()->diffInMinutes($s->last_seen_at, true) >= $idle) {
                    DB::table('pos_sessions')->where('id', $s->sid)->delete();
                    $s = null;
                }
                if ($s) {
                    if (! $s->last_seen_at || now()->diffInSeconds($s->last_seen_at, true) > 30) {
                        DB::table('pos_sessions')->where('id', $s->sid)->update(['last_seen_at' => now()]);
                    }
                    $user = $s;
                    break;
                }
            }
            if (! $user && $request->hasSession() && $request->session()->has(self::SESSION)) {
                // جلسة الكاشير انتهت (عدم استخدام): الجهاز يبقى مقفلاً حتى يدخل رمز
                $request->session()->forget(self::SESSION);
                $request->session()->put(self::SESSION_LOCK, true);
            }
        }
        $request->attributes->set('pos_user_resolved', $user);

        return $user;
    }

    /** الجهاز مقفل بعد خروج كاشير (الويب): يحتاج رمز PIN أو كلمة مرور المالك */
    public static function locked(Request $request): bool
    {
        return $request->hasSession() && (bool) $request->session()->get(self::SESSION_LOCK) && Inventory::complete()
            && DB::table('pos_users')->where('is_active', true)->exists();
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! Inventory::complete()) {
            return $next($request);
        }
        $path = preg_replace('#^.*?systempos/#', '', $request->path());
        $cfg = PosConfig::get();
        $user = self::resolve($request);
        // حساب الكاشير الخاص (admins.role = cashier): هو نفسه كاشير نقطة البيع المربوط به (pos_users.admin_id) بدون رمز PIN
        $admin = $request->user('admin');
        if ($admin?->role === 'cashier') {
            $user = DB::table('pos_users')->where('admin_id', $admin->id)->where('is_active', true)->first();
            if (! $user) {
                return response()->json(['error' => ['message' => 'حسابك غير مربوط بكاشير مفعّل. راجع المالك.', 'code' => 'cashier_unlinked']], 403);
            }
            $request->attributes->set('pos_account', true);
        }
        $request->attributes->set('pos_user', $user);
        $open = in_array($path, self::OPEN, true);
        // «PIN إلزامي» بدون أي كاشير نشط = لا قفل (وإلا لا أحد يقدر يدخل نقطة البيع)
        $need = $cfg['pin']['required'] && DB::table('pos_users')->where('is_active', true)->exists();
        if (! $user && ! $open && ! str_starts_with($path, 'pin/') && ($need || self::locked($request))) {
            return response()->json(['error' => ['message' => 'أدخل رمز الكاشير (PIN).', 'code' => 'pin_required']], 423);
        }
        // صلاحيات الكاشير (يشغّلها المالك ويوقفها من «الكاشيرية»، PosPerms) — «مدير» = كل شيء
        if ($user) {
            $need = PosPerms::need($path, $request->method());
            if (! PosPerms::allows($user, $need)) {
                $msg = $need === ['delete'] ? 'الحذف النهائي غير مسموح لك.' : ($need === ['manager'] ? 'هذه الصفحة للمالك أو المدير فقط.' : 'ليست لديك صلاحية لهذه الصفحة — راجع المالك.');

                return response()->json(['error' => ['message' => $msg, 'code' => 'cashier_forbidden']], 403);
            }
            // الصلاحية من المالك تكفي (حساب الكاشير الخاص دوره cashier فلا تمنعه admin.role)
            $request->attributes->set('pos_perm_ok', true);
        }

        return $next($request);
    }
}
