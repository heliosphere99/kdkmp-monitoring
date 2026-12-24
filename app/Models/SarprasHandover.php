<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SarprasHandover extends Model
{
    public const ACTIVITIES = [
        'penerimaan' => 'Penerimaan / Droping Masuk',
        'pengambilan' => 'Pengambilan ke Gudang / Vendor',
    ];

    public const ACTIVITY_SHORT = [
        'penerimaan' => 'Penerimaan',
        'pengambilan' => 'Pengambilan',
    ];

    public const QC_STATUSES = [
        'belum_qc' => 'Belum di-QC',
        'sudah_qc' => 'Sudah di-QC',
    ];

    protected $fillable = [
        'nomor_dokumen',
        'jenis_aktivitas',
        'tanggal_serah_terima',
        'jam_wib',
        'nomor_referensi',
        'perusahaan_pengirim',
        'asal_pengambilan',
        'plat_kendaraan_pengantar',
        'nama_kurir',
        'wa_kurir',
        'nama_penerima',
        'jabatan_penerima',
        'wa_penerima',
        'keterangan',
        'status_qc',
        'tanggal_qc',
        'nama_pemeriksa_qc',
        'photos',
        'public_token',
        'public_token_expires_at',
        'share_duration_days',
        'share_show_notes',
        'share_logo_mode',
        'share_views_count',
        'share_last_viewed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_serah_terima' => 'date',
            'tanggal_qc' => 'datetime',
            'photos' => 'array',
            'public_token_expires_at' => 'datetime',
            'share_duration_days' => 'integer',
            'share_show_notes' => 'boolean',
            'share_views_count' => 'integer',
            'share_last_viewed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SarprasHandoverItem::class, 'handover_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activityLabel(): string
    {
        return self::ACTIVITIES[$this->jenis_aktivitas] ?? ucfirst((string) $this->jenis_aktivitas);
    }

    public function activityShortLabel(): string
    {
        return self::ACTIVITY_SHORT[$this->jenis_aktivitas] ?? ucfirst((string) $this->jenis_aktivitas);
    }

    public function isQcDone(): bool
    {
        return ($this->status_qc ?? 'belum_qc') === 'sudah_qc';
    }

    public function qcStatusLabel(): string
    {
        return self::QC_STATUSES[$this->status_qc ?? 'belum_qc'] ?? 'Belum di-QC';
    }

    public function qcSummarySentence(): string
    {
        if (! $this->isQcDone()) {
            return 'Belum di-QC (Barang baru diterima)';
        }

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $tzLabel = kdkmp_tz_label();
        $tglPart = $this->tanggal_qc
            ? format_tanggal_id($this->tanggal_qc).', '.$this->tanggal_qc->copy()->setTimezone($tz)->format('H:i').' '.$tzLabel
            : '';
        $byPart = trim((string) ($this->nama_pemeriksa_qc ?? ''));

        $detail = trim(($tglPart !== '' ? $tglPart : '').($byPart !== '' ? ($tglPart !== '' ? ' oleh ' : 'oleh ').$byPart : ''));

        return $detail !== '' ? "Sudah di-QC — {$detail}" : 'Sudah di-QC';
    }

    public function getShareToken(): ?string
    {
        $val = trim((string) ($this->public_token ?? ''));

        return $val !== '' ? $val : null;
    }

    public function isShareExpired(): bool
    {
        if ($this->getShareToken() === null) {
            return false;
        }

        return $this->public_token_expires_at !== null && $this->public_token_expires_at->isPast();
    }

    public function isShareActive(): bool
    {
        return $this->getShareToken() !== null && ! $this->isShareExpired();
    }

    /**
     * Ringkasan masa berlaku link publik & metadata modal admin.
     *
     * @return array<string, mixed>
     */
    public function shareMetadata(): array
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $tzLabel = kdkmp_tz_label();
        $token = $this->getShareToken();
        $expiresAt = $this->public_token_expires_at;
        $durationDays = $this->share_duration_days;
        $hasToken = $token !== null;
        $isExpired = $this->isShareExpired();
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
            $expirySentence = $expiryBanner;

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

        $lastViewedFormatted = $this->share_last_viewed_at
            ? format_tanggal_id($this->share_last_viewed_at).' '.$this->share_last_viewed_at->copy()->setTimezone($tz)->format('H:i').' '.$tzLabel
            : null;

        return [
            'type' => 'penerimaan_sarpras',
            'has_token' => $hasToken,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'token' => $token,
            'url' => $token ? route('public.sarpras-handover.show', ['token' => $token]) : null,
            'expires_at_iso' => $expiresAt?->toIso8601String(),
            'expires_at_formatted' => $expiresAtFormatted,
            'expires_at_input' => $expiresAtInput,
            'duration_days' => $durationDays,
            'is_unlimited' => $hasToken && $expiresAt === null,
            'show_notes' => (bool) ($this->share_show_notes ?? true),
            'logo_mode' => in_array($this->share_logo_mode ?? 'both', ['logo_1', 'logo_2', 'both'], true)
                ? (string) $this->share_logo_mode
                : 'both',
            'views_count' => (int) ($this->share_views_count ?? 0),
            'last_viewed_at_formatted' => $lastViewedFormatted,
            'expiry_banner' => $expiryBanner,
            'expiry_sentence' => $expirySentence,
            'remaining_label' => $remainingLabel,
        ];
    }

    /**
     * Format nomor WA untuk tautan wa.me (62xxx) tanpa merusak data teks murni di DB.
     */
    public static function formatWaLinkNumber(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?: '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        return $digits;
    }
}
