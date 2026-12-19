<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** الكاشيرية: دور كاشير (129)، دخول PIN (130)، سجل العمليات (131)، تبديل الكاشير (204)، قفل الشاشة (205) */
class CashierController extends Base
{
    public const ROLES = ['cashier' => 'كاشير', 'supervisor' => 'مشرف', 'manager' => 'مدير (كل الصلاحيات)'];   // الصلاحيات التفصيلية لكل واحد: PosPerms

    /** GET systempos/cashiers */
    public function index(): JsonResponse
    {
        $rows = DB::table('pos_users as u')->leftJoin('admins as a', 'a.id', '=', 'u.admin_id')->orderBy('u.name')
            ->get(['u.*', 'a.name as admin', 'a.role as admin_role', 'a.username as login_username', 'a.is_active as login_active', 'a.last_login_at as login_last'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'role_label' => self::ROLES[$u->role] ?? $u->role,
                'is_active' => (bool) $u->is_active, 'admin_id' => $u->admin_id, 'admin' => $u->admin_role === 'cashier' ? null : $u->admin, 'last_login_at' => $u->last_login_at,
                // حساب الدخول الخاص بالكاشير (اسم مستخدم وكلمة مرور)
                'login' => $u->admin_role === 'cashier' ? ['username' => $u->login_username, 'enabled' => (bool) $u->login_active, 'last_login_at' => $u->login_last] : null,
                'perms' => \App\Services\Systempos\PosPerms::of($u)]);

        return response()->json(['cashiers' => $rows, 'roles' => self::ROLES, 'pin' => PosConfig::get()['pin'],
            // قائمة الصلاحيات + الافتراضي لكل دور (نموذج الكاشير: مفاتيح تشغيل/إيقاف)
            'perm_list' => \App\Services\Systempos\PosPerms::catalog(),
            'perm_defaults' => array_map(fn ($r) => \App\Services\Systempos\PosPerms::defaults($r), array_combine(array_keys(self::ROLES), array_keys(self::ROLES))),
            'admins' => DB::table('admins')->where('is_active', true)->where('role', '!=', 'cashier')->orderBy('name')->get(['id', 'name', 'role']),
            'login_url' => url('/'.\App\Services\AdminGate::path())]);
    }

    /** POST systempos/cashiers {id?, name, pin?, role, is_active, admin_id?} */
    public function save(Request $request): JsonResponse
    {
        $d = $request->validate([
            'id' => ['nullable', 'integer', 'exists:pos_users,id'],
            'name' => ['required', 'string', 'max:100'],
            'pin' => [$request->filled('id') || $request->boolean('login_enabled') ? 'nullable' : 'required', 'regex:/^\d{4,6}$/'],
            'role' => ['required', 'in:'.implode(',', array_keys(self::ROLES))],
            'is_active' => ['nullable', 'boolean'],
            'admin_id' => ['nullable', 'integer', 'exists:admins,id'],
            'login_enabled' => ['nullable', 'boolean'],
            'login_username' => ['nullable', 'string', 'regex:/^[a-zA-Z0-9._-]{3,40}$/'],
            'login_password' => ['nullable', 'string', 'min:8', 'max:100'],
            'perms' => ['nullable', 'array'], 'perms.*' => ['boolean'],
        ], ['name.*' => 'اكتب اسم الكاشير.', 'pin.*' => 'الرمز من 4 إلى 6 أرقام.', 'role.*' => 'اختر الدور.',
            'login_username.*' => 'اسم المستخدم 3–40 حرفاً إنجليزياً أو أرقاماً (بدون مسافات).', 'login_password.*' => 'كلمة المرور 8 أحرف على الأقل.']);
        // المدير بالـ PIN يحتاج حساب المالك/المدير (حتى لا يرفع موظف صلاحياته)
        if ($d['role'] === 'manager' && $request->user('admin')->role !== 'owner') {
            throw ValidationException::withMessages(['role' => 'دور «مدير» يضيفه المالك فقط.']);
        }
        if (! empty($d['pin'])) {
            foreach (DB::table('pos_users')->when($d['id'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id))->pluck('pin_hash') as $h) {
                if (Hash::check($d['pin'], $h)) {
                    throw ValidationException::withMessages(['pin' => 'هذا الرمز مستخدم لكاشير آخر. اختر رمزاً مختلفاً.']);
                }
            }
        }
        $old = ! empty($d['id']) ? DB::table('pos_users')->where('id', $d['id'])->first() : null;
        $account = $old?->admin_id ? \App\Models\Admin::where('id', $old->admin_id)->where('role', 'cashier')->first() : null;
        $row = ['name' => $d['name'], 'role' => $d['role'], 'is_active' => (bool) ($d['is_active'] ?? true), 'admin_id' => $d['admin_id'] ?? null, 'updated_at' => now()];
        // الصلاحيات (تشغيل/إيقاف لكل واحدة) — الطلب بدونها يبقي المحفوظ
        if (array_key_exists('perms', $d) && \App\Support\Has::column('pos_users', 'perms')) {
            $keys = array_keys(\App\Services\Systempos\PosPerms::KEYS);
            $perms = $d['perms'] === null ? null : array_map('boolval', array_intersect_key($d['perms'], array_flip($keys)));
            // «الحذف النهائي» يعطيه ويسحبه المالك فقط: غير المالك يبقى المحفوظ كما هو
            if ($perms !== null && $request->user('admin')->role !== 'owner') {
                $was = $old ? \App\Services\Systempos\PosPerms::of($old)['delete'] : false;
                if (! empty($perms['delete']) && ! $was) {
                    throw ValidationException::withMessages(['perms' => 'صلاحية «الحذف النهائي» يعطيها المالك فقط.']);
                }
                $perms['delete'] = $was;
            }
            $row['perms'] = $perms === null ? null : json_encode($perms);
        }
        // حساب دخول خاص للكاشير (اسم مستخدم + كلمة مرور): نقطة البيع فقط — admins.role = cashier
        if ($request->has('login_enabled')) {
            $row['admin_id'] = $this->saveLogin($request, $d, $account, $row['is_active']);
        } elseif ($account) {
            $row['admin_id'] = $account->id;   // طلب قديم بدون حقول الحساب: يبقى الربط
            $account->forceFill(['name' => $d['name'], 'is_active' => $row['is_active'] && $account->is_active])->save();
        }
        if (empty($d['pin']) && ! $old) {
            $d['pin'] = null;   // كاشير بحساب دخول فقط: رمز عشوائي لا يُعرف (لا يدخل بالـ PIN)
            $row['pin_hash'] = Hash::make(Str::random(40));
        }
        if (! empty($d['pin'])) {
            $row += ['pin_hash' => Hash::make($d['pin']), 'failed' => 0, 'locked_until' => null];
        }
        if (! empty($d['id'])) {
            DB::table('pos_users')->where('id', $d['id'])->update($row);
            if (! $row['is_active'] || ! empty($d['pin'])) {
                DB::table('pos_sessions')->where('pos_user_id', $d['id'])->delete();
            }
            $id = (int) $d['id'];
        } else {
            $id = DB::table('pos_users')->insertGetId($row + ['created_at' => now()]);
        }
        $this->audit($request, 'cashier.save', 'pos_user', $id, ['name' => $d['name'], 'role' => $d['role']] + (isset($row['perms']) ? ['perms' => $row['perms']] : []));

        return response()->json(['message' => 'تم حفظ الكاشير.', 'id' => $id]);
    }

    /** ينشئ/يحدّث/يوقف حساب دخول الكاشير ويرجع admin_id للربط (أو null) */
    private function saveLogin(Request $request, array $d, ?\App\Models\Admin $account, bool $active): ?int
    {
        if (! in_array($request->user('admin')?->role, ['owner', 'manager'], true)) {
            throw ValidationException::withMessages(['login_username' => 'حسابات دخول الكاشير يضيفها المالك أو المدير فقط.']);
        }
        if (! $request->boolean('login_enabled')) {
            $account?->forceFill(['is_active' => false])->save();   // يبقى للسجلات، ولا يقدر يدخل

            return $account?->id ?? ($d['admin_id'] ?? null);
        }
        $username = strtolower((string) ($d['login_username'] ?? ''));
        if ($username === '') {
            throw ValidationException::withMessages(['login_username' => 'اكتب اسم مستخدم للكاشير.']);
        }
        if (\App\Models\Admin::where('id', '!=', $account?->id ?? 0)->where(fn ($q) => $q->where('username', $username)->orWhere('email', $username))->exists()) {
            throw ValidationException::withMessages(['login_username' => 'اسم المستخدم مستخدم. اختر اسماً آخر.']);
        }
        if (! $account && empty($d['login_password'])) {
            throw ValidationException::withMessages(['login_password' => 'اكتب كلمة مرور للكاشير (8 أحرف على الأقل).']);
        }
        $account ??= new \App\Models\Admin(['email' => 'cashier-'.Str::lower(Str::random(12)).'@pos.invalid', 'role' => 'cashier']);
        $account->forceFill(['name' => $d['name'], 'username' => $username, 'role' => 'cashier', 'two_factor' => false, 'is_active' => $active]);
        if (! empty($d['login_password'])) {
            $account->password = Hash::make($d['login_password']);   // تغيير كلمة المرور يطلّع جلساته (SessionFresh)
        }
        $account->save();

        return $account->id;
    }

    /** POST systempos/pin/login {pin, device?} — دخول أو تبديل الكاشير */
    public function login(Request $request): JsonResponse
    {
        $request->validate(['pin' => ['required', 'regex:/^\d{4,6}$/']], ['pin.*' => 'الرمز من 4 إلى 6 أرقام.']);
        $pin = (string) $request->input('pin');
        // 5 رموز خاطئة من نفس حساب اللوحة ← انتظار 15 دقيقة (لا تخمين لرمز المشرف)
        $tries = 'pos-pin-fail:'.$this->adminId($request);
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($tries, 5)) {
            $mins = max(1, (int) ceil(\Illuminate\Support\Facades\RateLimiter::availableIn($tries) / 60));
            throw ValidationException::withMessages(['pin' => "محاولات خاطئة كثيرة. حاول بعد {$mins} دقيقة."]);
        }
        $found = null;
        foreach (DB::table('pos_users')->where('is_active', true)->get() as $u) {
            if (Hash::check($pin, $u->pin_hash)) {
                $found = $u;
                break;
            }
        }
        if (! $found) {
            \Illuminate\Support\Facades\RateLimiter::hit($tries, 15 * 60);
            Sales::activity('pin.failed', null, null, [], $this->ctx($request), false);

            throw ValidationException::withMessages(['pin' => 'رمز غير صحيح.']);
        }
        if ($found->locked_until && now()->lt($found->locked_until)) {
            throw ValidationException::withMessages(['pin' => 'الحساب مقفل مؤقتاً.']);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($tries);
        $token = Str::random(48);
        DB::table('pos_sessions')->where('pos_user_id', $found->id)->where('last_seen_at', '<', now()->subDays(2))->delete();
        DB::table('pos_sessions')->insert(['pos_user_id' => $found->id, 'token_hash' => hash('sha256', $token), 'admin_id' => $this->adminId($request),
            'device' => mb_substr((string) $request->input('device', $request->userAgent()), 0, 120), 'last_seen_at' => now(), 'created_at' => now()]);
        DB::table('pos_users')->where('id', $found->id)->update(['last_login_at' => now(), 'failed' => 0]);
        // إنهاء جلسة الكاشير السابق على نفس الجهاز (التبديل)
        foreach (array_unique(array_filter([(string) $request->header('X-POS-User'), $request->hasSession() ? (string) $request->session()->get(\App\Http\Middleware\PosCashier::SESSION, '') : ''])) as $old) {
            DB::table('pos_sessions')->where('token_hash', hash('sha256', $old))->delete();
        }
        // الويب: الكاشير مربوط بجلسة اللوحة نفسها (حذف الرأس لا يرجّع صلاحيات المالك)
        if ($request->hasSession()) {
            $request->session()->put(\App\Http\Middleware\PosCashier::SESSION, $token);
            // جهاز دخل عليه كاشير/مشرف = جهاز كاشير: بعد خروجه يبقى مقفلاً حتى رمز أو كلمة مرور المالك
            if ($found->role !== 'manager') {
                $request->session()->put(\App\Http\Middleware\PosCashier::SESSION_LOCK, true);
            }
        }
        Sales::activity('pin.login', 'pos_user', $found->id, ['name' => $found->name], ['pos_user_id' => $found->id] + $this->ctx($request));

        return response()->json(['token' => $token, 'user' => ['id' => $found->id, 'name' => $found->name, 'role' => $found->role, 'role_label' => self::ROLES[$found->role]],
            'idle_minutes' => (int) PosConfig::get()['pin']['idle_minutes']]);
    }

    /** POST systempos/pin/logout */
    public function logout(Request $request): JsonResponse
    {
        $u = \App\Http\Middleware\PosCashier::resolve($request);
        foreach (array_unique(array_filter([(string) $request->header('X-POS-User'), $request->hasSession() ? (string) $request->session()->get(\App\Http\Middleware\PosCashier::SESSION, '') : ''])) as $t) {
            DB::table('pos_sessions')->where('token_hash', hash('sha256', $t))->delete();
        }
        if ($request->hasSession()) {
            $request->session()->forget(\App\Http\Middleware\PosCashier::SESSION);
            // خروج كاشير/مشرف: الجهاز يبقى مقفلاً (رمز PIN أو كلمة مرور المالك) — لا يرجع لصلاحيات المالك تلقائياً
            if ($u && $u->role !== 'manager') {
                $request->session()->put(\App\Http\Middleware\PosCashier::SESSION_LOCK, true);
            }
        }

        return response()->json(['message' => 'تم الخروج.']);
    }

    /** POST systempos/pin/reset { password } — المالك نسي رموز الكاشير: يوقف «PIN إلزامي» بكلمة مرور لوحة التحكم ثم يضبط رموزاً جديدة */
    public function reset(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        if (! $admin || $admin->role !== 'owner') {
            return response()->json(['error' => ['message' => 'هذا للمالك فقط. اطلب منه يفتح نقطة البيع.']], 403);
        }
        if (! Hash::check((string) $request->input('password'), $admin->password)) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صحيحة.']);
        }
        // الجهاز مقفل بعد خروج كاشير: كلمة مرور المالك تفتحه فقط (بدون إيقاف «PIN إلزامي»)
        if (\App\Http\Middleware\PosCashier::locked($request) && ! PosConfig::get()['pin']['required']) {
            $request->session()->forget(\App\Http\Middleware\PosCashier::SESSION_LOCK);
            Sales::activity('pin.unlock', null, null, [], $this->ctx($request));

            return response()->json(['message' => 'تم فتح الجهاز.']);
        }
        if ($request->hasSession()) {
            $request->session()->forget(\App\Http\Middleware\PosCashier::SESSION_LOCK);
        }
        PosConfig::set(['pin' => ['required' => false]]);
        Sales::activity('pin.reset', null, null, [], $this->ctx($request));
        \Illuminate\Support\Facades\Log::warning('[أمان] إيقاف رمز الكاشير الإلزامي من شاشة القفل (نسيان الرمز)', ['admin' => $admin->id, 'ip' => $request->ip()]);

        return response()->json(['message' => 'تم إيقاف رمز الكاشير الإلزامي. اضبط رموزاً جديدة من الإعدادات ← الكاشير والأمان.']);
    }

    /** GET systempos/pin/status */
    public function status(Request $request): JsonResponse
    {
        $u = $this->posUser($request);
        $cfg = PosConfig::get()['pin'];

        $has = DB::table('pos_users')->where('is_active', true)->exists();

        return response()->json(['required' => ((bool) $cfg['required'] && $has) || (! $u && \App\Http\Middleware\PosCashier::locked($request)), 'idle_minutes' => (int) $cfg['idle_minutes'],
            'has_cashiers' => $has, 'account' => (bool) $request->attributes->get('pos_account'),
            'user' => $u ? ['id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'role_label' => self::ROLES[$u->role] ?? $u->role] : null]);
    }

    /** GET systempos/activity?action=&pos_user_id=&alerts=1&from=&to=&page= — سجل العمليات (131) */
    public function activity(Request $request): JsonResponse
    {
        $q = DB::table('pos_activity as x')->leftJoin('pos_users as u', 'u.id', '=', 'x.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 'x.admin_id')
            ->when($request->query('action'), fn ($w, $v) => $w->where('x.action', 'like', $v.'%'))
            ->when($request->integer('pos_user_id'), fn ($w, $v) => $w->where('x.pos_user_id', $v))
            ->when($request->boolean('alerts'), fn ($w) => $w->where('x.alert', true))
            ->when($request->query('from'), fn ($w, $v) => $w->where('x.created_at', '>=', MovementController::kwt($v)))
            ->when($request->query('to'), fn ($w, $v) => $w->where('x.created_at', '<', MovementController::kwt($v, true)));
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));
        $labels = ['sale' => 'بيع', 'void' => 'إلغاء فاتورة', 'debt_payment' => 'تحصيل آجل', 'hold' => 'تعليق فاتورة', 'held.delete' => 'حذف معلّقة', 'delete' => 'حذف فاتورة نهائياً',
            'pin.login' => 'دخول كاشير', 'pin.failed' => 'رمز خاطئ', 'return' => 'مرتجع'];
        $rows = $q->orderByDesc('x.id')->forPage($page, 60)->get(['x.*', 'u.name as cashier', 'a.name as admin'])->map(function ($r) use ($labels) {
            $d = json_decode((string) $r->details, true) ?: [];

            return ['id' => $r->id, 'action' => $r->action, 'label' => $labels[$r->action] ?? (str_starts_with($r->action, 'alert.') ? '⚠️ '.($d['title'] ?? 'تنبيه') : $r->action),
                'who' => $r->cashier ?: $r->admin, 'ref_type' => $r->ref_type, 'ref_id' => $r->ref_id, 'details' => $d, 'alert' => (bool) $r->alert, 'at' => $r->created_at];
        });

        return response()->json(['activity' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 60))]);
    }
}
