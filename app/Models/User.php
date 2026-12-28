<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const JABATAN_LIST = [
        'Manajer',
        'Asisten Manajer',
        'Kasir',
        'Pramuniaga',
        'Supir',
        'Keamanan',
        'Kebersihan',
    ];

    protected $attributes = [
        'role_jabatan' => 'Pramuniaga',
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'username',
        'email',
        'avatar_path',
        'password',
        'role_jabatan',
        'is_active',
        'last_seen_at',
        'last_login_at',
        'last_logout_at',
        'last_ip',
        'last_isp',
        'last_device',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_logout_at' => 'datetime',
        ];
    }

    public function isManager(): bool
    {
        return $this->role_jabatan === 'Manajer';
    }

    public function getInitialsAttribute(): string
    {
        $name = trim((string) ($this->name ?? 'U'));
        if ($name === '') {
            return 'U';
        }

        return mb_strtoupper(mb_substr($name, 0, 1));
    }

    public function getAvatarUrlAttribute(): ?string
    {
        $path = trim((string) ($this->avatar_path ?? ''));
        if ($path === '') {
            return null;
        }

        $safeName = basename(str_replace('\\', '/', $path));
        if ($safeName === '' || ! preg_match('/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp)$/i', $safeName)) {
            return null;
        }

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if (! $disk->exists('avatars/'.$safeName)) {
            return null;
        }

        return route('profil.avatar.show', ['filename' => $safeName]);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class);
    }
}
