<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarprasIncident extends Model
{
    public const SCOPES = [
        'aset_sarpras' => 'Aset SARPRAS Terdata',
        'bangunan_fasilitas' => 'Bangunan & Fasilitas Gerai',
        'bencana_keamanan' => 'Bencana Alam / Keamanan',
    ];

    public const TYPES = [
        'Kerusakan Ringan',
        'Kerusakan Berat',
        'Kehilangan / Kemalingan',
        'Bencana Alam / Banjir',
        'Kerusakan Bangunan',
        'Servis Berkala',
        'Lainnya',
    ];

    public const PRIORITIES = [
        'normal' => 'Normal',
        'penting' => 'Penting',
        'darurat' => 'Darurat',
    ];

    public const IMPACTS = [
        'buka_normal' => 'Gerai Tetap Buka',
        'terbatas' => 'Operasional Terbatas',
        'tutup_sementara' => 'Tutup Sementara',
    ];

    public const STATUSES = [
        'Dilaporkan',
        'Diverifikasi',
        'Dalam Penanganan / Perbaikan',
        'Selesai',
        'Dihapuskan',
    ];

    protected $fillable = [
        'kode_laporan',
        'asset_id',
        'identitas_unit',
        'cakupan_laporan',
        'bagian_atau_lokasi',
        'tanggal_kejadian',
        'jenis_kejadian',
        'prioritas',
        'dampak_operasional',
        'pihak_terkait',
        'deskripsi_kejadian',
        'status_penanganan',
        'tindakan_perbaikan',
        'tanggal_selesai',
        'estimasi_kerugian',
        'biaya_perbaikan',
        'photos_before',
        'photos_after',
        'catatan',
        'reported_by',
        'handled_by',
        'share_token',
        'share_expires_at',
        'share_duration_days',
        'share_show_notes',
        'share_logo_mode',
        'share_views_count',
        'share_last_viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_kejadian' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'estimasi_kerugian' => 'decimal:2',
            'biaya_perbaikan' => 'decimal:2',
            'photos_before' => 'array',
            'photos_after' => 'array',
            'share_expires_at' => 'datetime',
            'share_duration_days' => 'integer',
            'share_show_notes' => 'boolean',
            'share_views_count' => 'integer',
            'share_last_viewed_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(SarprasAsset::class, 'asset_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function getShareToken(): ?string
    {
        $val = trim((string) ($this->share_token ?? ''));

        return $val !== '' ? $val : null;
    }

    public function isShareExpired(): bool
    {
        if ($this->getShareToken() === null) {
            return false;
        }

        return $this->share_expires_at !== null && $this->share_expires_at->isPast();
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
        $expiresAt = $this->share_expires_at;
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

        $lastViewedFormatted = $this->share_last_viewed_at
            ? format_tanggal_id($this->share_last_viewed_at).' '.$this->share_last_viewed_at->copy()->setTimezone($tz)->format('H:i').' '.$tzLabel
            : null;

        return [
            'type' => 'kejadian',
            'has_token' => $hasToken,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'token' => $token,
            'url' => $token ? route('public.incident.show', ['token' => $token]) : null,
            'expires_at_iso' => $expiresAt?->toIso8601String(),
            'expires_at_formatted' => $expiresAtFormatted,
            'expires_at_input' => $expiresAtInput,
            'duration_days' => $durationDays,
            'is_unlimited' => $hasToken && $expiresAt === null,
            'show_notes' => (bool) ($this->share_show_notes ?? false),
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

    public function objectTitle(): string
    {
        if ($this->asset) {
            return trim($this->asset->nama_aset.($this->asset->kode_aset ? " ({$this->asset->kode_aset})" : ''));
        }

        return $this->bagian_atau_lokasi ?: (self::SCOPES[$this->cakupan_laporan] ?? 'Fasilitas Gerai');
    }
}
