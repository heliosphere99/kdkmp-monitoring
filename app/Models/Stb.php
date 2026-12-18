<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stb extends Model
{
    protected $fillable = [
        'no_stb',
        'no_do',
        'no_po',
        'tanggal_terima',
        'supplier_id',
        'received_by',
        'catatan',
        'photos',
        'qc_status',
        'share_token',
        'share_expires_at',
        'share_duration_days',
        'share_show_notes',
        'share_logo_mode',
        'share_views_count',
        'share_last_viewed_at',
        'qc_share_token',
        'qc_share_expires_at',
        'qc_share_duration_days',
        'qc_share_show_notes',
        'qc_share_logo_mode',
        'qc_share_views_count',
        'qc_share_last_viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terima' => 'datetime',
            'photos' => 'array',
            'share_expires_at' => 'datetime',
            'share_duration_days' => 'integer',
            'share_show_notes' => 'boolean',
            'share_views_count' => 'integer',
            'share_last_viewed_at' => 'datetime',
            'qc_share_expires_at' => 'datetime',
            'qc_share_duration_days' => 'integer',
            'qc_share_show_notes' => 'boolean',
            'qc_share_views_count' => 'integer',
            'qc_share_last_viewed_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StbItem::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QcInspection::class);
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'stb_id');
    }

    public function sharePrefix(string $type = 'stb'): string
    {
        return $type === 'qc' ? 'qc_share_' : 'share_';
    }

    public function getShareToken(string $type = 'stb'): ?string
    {
        $col = $this->sharePrefix($type).'token';
        $val = trim((string) ($this->{$col} ?? ''));

        return $val !== '' ? $val : null;
    }

    public function isShareExpired(string $type = 'stb'): bool
    {
        $token = $this->getShareToken($type);
        if ($token === null) {
            return false;
        }

        $expCol = $this->sharePrefix($type).'expires_at';
        $expiresAt = $this->{$expCol};

        return $expiresAt !== null && $expiresAt->isPast();
    }

    public function isShareActive(string $type = 'stb'): bool
    {
        $token = $this->getShareToken($type);
        if ($token === null) {
            return false;
        }

        return ! $this->isShareExpired($type);
    }

    /**
     * Ringkasan info masa berlaku, teks sisa waktu, serta payload siap pakai modal admin & halaman publik.
     *
     * @return array<string, mixed>
     */
    public function shareMetadata(string $type = 'stb'): array
    {
        $prefix = $this->sharePrefix($type);
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $tzLabel = kdkmp_tz_label();

        $token = $this->getShareToken($type);
        $expiresAt = $this->{$prefix.'expires_at'};
        $durationDays = $this->{$prefix.'duration_days'};
        $showNotes = (bool) ($this->{$prefix.'show_notes'} ?? false);
        $logoMode = in_array($this->{$prefix.'logo_mode'} ?? 'both', ['logo_1', 'logo_2', 'both'], true)
            ? (string) $this->{$prefix.'logo_mode'}
            : 'both';
        $viewsCount = (int) ($this->{$prefix.'views_count'} ?? 0);
        $lastViewedAt = $this->{$prefix.'last_viewed_at'};

        $hasToken = $token !== null;
        $isExpired = $this->isShareExpired($type);
        $isActive = $hasToken && ! $isExpired;

        $expiresAtFormatted = $expiresAt
            ? format_tanggal_id($expiresAt).' '.$expiresAt->copy()->setTimezone($tz)->format('H:i').' '.$tzLabel
            : null;
        $expiresAtInput = $expiresAt
            ? $expiresAt->copy()->setTimezone($tz)->format('Y-m-d\TH:i')
            : '';

        if (! $hasToken) {
            $expiryBanner = 'Link publik belum dibuat.';
            $expirySentence = 'Link belum aktif.';
            $remainingLabel = '-';
        } elseif ($expiresAt === null) {
            $expiryBanner = 'Link ini berlaku tanpa batas waktu.';
            $expirySentence = 'Link ini berlaku tanpa batas waktu.';
            $remainingLabel = 'Tanpa Batas Waktu';
        } elseif ($isExpired) {
            $expiryBanner = "Link ini telah kedaluwarsa pada {$expiresAtFormatted}.";
            $expirySentence = "Link ini telah kedaluwarsa pada {$expiresAtFormatted}.";
            $remainingLabel = 'Kedaluwarsa';
        } else {
            $expiryBanner = $durationDays
                ? "Link ini hanya berlaku selama {$durationDays} hari (aktif hingga {$expiresAtFormatted})."
                : "Link ini aktif hingga {$expiresAtFormatted}.";
            $expirySentence = $durationDays
                ? "Link ini hanya berlaku selama {$durationDays} hari (aktif hingga {$expiresAtFormatted})."
                : "Link ini berlaku hingga {$expiresAtFormatted}.";

            $diffMinutes = max(1, (int) now($tz)->diffInMinutes($expiresAt->copy()->setTimezone($tz), false));
            $daysLeft = intdiv($diffMinutes, 1440);
            $hoursLeft = intdiv($diffMinutes % 1440, 60);
            $minsLeft = $diffMinutes % 60;

            if ($daysLeft > 0) {
                $remainingLabel = "{$daysLeft} hari".($hoursLeft > 0 ? " {$hoursLeft} jam" : '');
            } elseif ($hoursLeft > 0) {
                $remainingLabel = "{$hoursLeft} jam".($minsLeft > 0 ? " {$minsLeft} menit" : '');
            } else {
                $remainingLabel = "{$minsLeft} menit";
            }
        }

        $publicUrl = $token
            ? ($type === 'qc' ? route('public.qc.show', ['token' => $token]) : route('public.stb.show', ['token' => $token]))
            : null;

        $lastViewedFormatted = $lastViewedAt
            ? format_tanggal_id($lastViewedAt).' '.$lastViewedAt->copy()->setTimezone($tz)->format('H:i').' '.$tzLabel
            : null;

        return [
            'type' => $type,
            'has_token' => $hasToken,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'token' => $token,
            'url' => $publicUrl,
            'expires_at_iso' => $expiresAt?->toIso8601String(),
            'expires_at_formatted' => $expiresAtFormatted,
            'expires_at_input' => $expiresAtInput,
            'duration_days' => $durationDays,
            'is_unlimited' => $hasToken && $expiresAt === null,
            'show_notes' => $showNotes,
            'logo_mode' => $logoMode,
            'views_count' => $viewsCount,
            'last_viewed_at_formatted' => $lastViewedFormatted,
            'expiry_banner' => $expiryBanner,
            'expiry_sentence' => $expirySentence,
            'remaining_label' => $remainingLabel,
        ];
    }
}
