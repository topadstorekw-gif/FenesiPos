<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * مدير لوحة التحكم
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property ?string $username
 * @property ?string $phone
 * @property string $role owner | manager | staff
 * @property bool $two_factor
 * @property int $failed_attempts
 * @property ?\Illuminate\Support\Carbon $locked_until
 * @property bool $is_active
 * @property bool $is_developer حساب المطوّر (مالك + صفحة «المطوّر») — لا يُنشأ إلا من السيرفر: php artisan fenesipos:developer
 */
class Admin extends Authenticatable
{
    public const ROLES = ['owner' => 'المالك', 'manager' => 'مدير', 'staff' => 'موظف', 'cashier' => 'كاشير'];

    protected $fillable = ['name', 'email', 'username', 'phone', 'password', 'role', 'two_factor', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',          // تشفير تلقائي لكلمة المرور
            'two_factor' => 'boolean',
            'is_active' => 'boolean',
            'is_developer' => 'boolean',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** البيانات التي تُرسل للواجهة (بدون أي معلومات حساسة) */
    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'role' => $this->role,
            'role_ar' => $this->is_developer ? 'المطوّر' : (self::ROLES[$this->role] ?? $this->role),
            'developer' => (bool) $this->is_developer,
        ];
    }
}
