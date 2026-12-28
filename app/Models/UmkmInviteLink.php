<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UmkmInviteLink extends Model
{
    public const DURATION_OPTIONS = [3, 7, 14];

    protected $fillable = [
        'token',
        'label',
        'duration_days',
        'expires_at',
        'max_submissions',
        'submissions_count',
        'is_active',
        'revoked_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration_days' => 'integer',
            'expires_at' => 'datetime',
            'max_submissions' => 'integer',
            'submissions_count' => 'integer',
            'is_active' => 'boolean',
            'revoked_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isQuotaFull(): bool
    {
        return $this->max_submissions !== null
            && $this->max_submissions > 0
            && $this->submissions_count >= $this->max_submissions;
    }

    public function isUsable(): bool
    {
        return $this->is_active && $this->revoked_at === null && ! $this->isExpired() && ! $this->isQuotaFull();
    }

    public function getStatusKeyAttribute(): string
    {
        if (! $this->is_active || $this->revoked_at !== null) {
            return 'revoked';
        }
        if ($this->isExpired()) {
            return 'expired';
        }
        if ($this->isQuotaFull()) {
            return 'full';
        }

        return 'active';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_key) {
            'revoked' => 'Dicabut',
            'expired' => 'Kedaluwarsa',
            'full' => 'Kuota Penuh',
            default => 'Aktif',
        };
    }

    public function getPublicUrlAttribute(): string
    {
        return route('umkm.public.form', ['token' => $this->token]);
    }
}
