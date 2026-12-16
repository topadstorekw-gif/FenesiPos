<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// تتبع نشاط العملاء: إنهاء الزيارات الخاملة وحذف السجلات الأقدم من مدة الاحتفاظ
// (يعمل تلقائياً أيضاً من لوحة التحكم، وهذا للسيرفرات التي فيها cron لـ schedule:run)
Artisan::command('activity:prune', function () {
    $closed = \App\Services\Activity::closeIdle(null, 5000);
    $n = \App\Services\Activity::prune(100);
    $this->info("visits closed: {$closed}, old logs deleted: {$n}");
})->purpose('Close idle visits and delete activity logs older than the retention period');
\Illuminate\Support\Facades\Schedule::command('activity:prune')->hourly();

// إشعارات التطبيق المجدولة (تُرسل أيضاً تلقائياً عند فتح التطبيق أو لوحة التحكم إن لم يوجد cron)
Artisan::command('app-push:due', function () {
    $this->info('sent: '.app(\App\Services\AppPush::class)->runDue());
})->purpose('Send scheduled mobile app notifications that are due');
\Illuminate\Support\Facades\Schedule::command('app-push:due')->everyMinute();

// النسخ الاحتياطي التلقائي اليومي (يعمل أيضاً تلقائياً بعد أي زيارة للموقع إذا حان موعده ولم يوجد cron)
Artisan::command('backup:auto {--force}', function () {
    $auto = app(\App\Services\BackupAuto::class);
    if (! $this->option('force') && ! $auto->due()) {
        return $this->info('not due');
    }
    if (! \Illuminate\Support\Facades\Cache::add('backup_auto.lock', 1, 3600)) {
        return $this->info('already running');
    }
    try {
        $r = $auto->run();
    } finally {
        \Illuminate\Support\Facades\Cache::forget('backup_auto.lock');
    }
    $this->info('status: '.$r['last_status'].' '.($r['last_error'] ?? '').' email: '.($r['last_email'] ?? '-').' '.($r['last_email_error'] ?? ''));
})->purpose('Daily automatic backup (server copy + encrypted data copy by email)');
\Illuminate\Support\Facades\Schedule::command('backup:auto')->hourly();

// الوضع الليلي للمتجر: يولّد css/dark.css و css/links-dark.css من style.css و links.css (بعد أي تعديل عليهما)
Artisan::command('store:dark-css', function () {
    foreach (\App\Support\DarkCss::all() as $file => $css) {
        file_put_contents(public_path($file), $css);
        $this->info($file.': '.strlen($css).' bytes');
    }
})->purpose('Build the store dark mode CSS from style.css and links.css');

// حساب المطوّر (مالك + صفحة «المطوّر» لقفل أقسام اللوحة) — من Terminal السيرفر فقط:
//   cd /www/wwwroot/<الدومين>/fenesipos-app && php artisan fenesipos:developer <اسم الدخول> --email=<بريدك>
// يسأل عن كلمة المرور (لا تُكتب في الأمر). إذا كان الحساب موجوداً يحدّث كلمة مروره ويجعله مطوّراً.
Artisan::command('fenesipos:developer {username} {--email=} {--name=المطوّر}', function () {
    if (! \Illuminate\Support\Facades\Schema::hasColumn('admins', 'is_developer')) {
        return $this->error('شغّل «تحديث الآن» من لوحة التحكم أولاً (php artisan migrate).') ?? 1;
    }
    $username = trim((string) $this->argument('username'));
    if (! preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
        return $this->error('اسم الدخول: 3–40 حرف إنجليزي أو رقم أو . _ -') ?? 1;
    }
    $admin = \App\Models\Admin::where('username', $username)->first();
    $email = trim((string) $this->option('email'));
    if (! $admin && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $this->error('اكتب بريدك الصحيح: --email=you@example.com (رمز التحقق للدخول يصل عليه)') ?? 1;
    }
    if ($email !== '' && \App\Models\Admin::where('email', $email)->when($admin, fn ($q) => $q->where('id', '!=', $admin->id))->exists()) {
        return $this->error('هذا البريد مستخدم لحساب آخر في اللوحة.') ?? 1;
    }
    $pass = (string) $this->secret('كلمة المرور (10 أحرف على الأقل)');
    if (mb_strlen($pass) < 10) {
        return $this->error('كلمة المرور قصيرة.') ?? 1;
    }
    if ($pass !== (string) $this->secret('أعد كتابة كلمة المرور')) {
        return $this->error('كلمتا المرور غير متطابقتين.') ?? 1;
    }
    $admin ??= new \App\Models\Admin(['username' => $username, 'name' => (string) $this->option('name')]);
    if ($email !== '') {
        $admin->email = $email;
    }
    $admin->password = $pass;
    $admin->role = 'owner';
    $admin->is_active = true;
    $admin->is_developer = true;
    $admin->save();
    $this->info("✓ حساب المطوّر جاهز: {$username} — ادخل من صفحة دخول لوحة التحكم، وستجد «المطوّر» في القائمة.");

    return 0;
})->purpose('Create or update the FenesiPos developer account (developer page to lock dashboard sections)');
