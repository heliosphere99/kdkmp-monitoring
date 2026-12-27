<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgrinasTransfer extends Model
{
    protected $fillable = [
        'nomor_setoran',
        'shift_reconciliation_id',
        'tanggal_shift',
        'tanggal_transfer',
        'nominal',
        'agrinas_bank_account_id',
        'bank_tujuan',
        'nama_bank_snapshot',
        'nomor_rekening',
        'nomor_rekening_snapshot',
        'atas_nama_snapshot',
        'nomor_referensi',
        'catatan',
        'photos',
        'struk_close_shift_doc',
        'bukti_transfer_doc',
        'extra_attachments',
        'ai_verification_status',
        'ai_db_amount',
        'ai_close_shift_amount',
        'ai_transfer_amount',
        'ai_raw_result',
        'ai_verified_at',
        'user_validated_at',
        'user_validated_by',
        'created_by',
        'status_verifikasi',
        'verified_by',
        'public_token',
        'public_token_expires_at',
        'share_duration_days',
        'share_show_notes',
        'share_logo_mode',
        'share_views_count',
        'share_last_viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_shift' => 'date',
            'tanggal_transfer' => 'datetime',
            'nominal' => 'decimal:2',
            'photos' => 'array',
            'struk_close_shift_doc' => 'array',
            'bukti_transfer_doc' => 'array',
            'extra_attachments' => 'array',
            'ai_db_amount' => 'decimal:2',
            'ai_close_shift_amount' => 'decimal:2',
            'ai_transfer_amount' => 'decimal:2',
            'ai_raw_result' => 'array',
            'ai_verified_at' => 'datetime',
            'user_validated_at' => 'datetime',
            'public_token_expires_at' => 'datetime',
            'share_duration_days' => 'integer',
            'share_show_notes' => 'boolean',
            'share_views_count' => 'integer',
            'share_last_viewed_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AgrinasBankAccount::class, 'agrinas_bank_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_validated_by');
    }

    public function shiftReconciliation(): BelongsTo
    {
        return $this->belongsTo(ShiftReconciliation::class);
    }

    public function displayNomorSetoran(): string
    {
        return $this->nomor_setoran ?: ('STR-AGR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }

    public function displayBankName(): string
    {
        return $this->nama_bank_snapshot ?: ($this->bank_tujuan ?: '-');
    }

    public function displayAccountNumber(): string
    {
        return $this->nomor_rekening_snapshot ?: ($this->nomor_rekening ?: '-');
    }

    public function displayAccountHolder(): string
    {
        return $this->atas_nama_snapshot ?: 'PT. Agrinas Pangan Nusantara';
    }

    public function aiStatusLabel(): string
    {
        return match ($this->ai_verification_status) {
            'matched' => 'COCOK (3-Arah)',
            'mismatch' => 'TIDAK COCOK (Selisih)',
            'error' => 'Gagal Analisis AI',
            default => 'Belum Diverifikasi AI',
        };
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
            'type' => 'setoran_agrinas',
            'has_token' => $hasToken,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'token' => $token,
            'url' => $token ? route('public.agrinas-deposit.show', ['token' => $token]) : null,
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

    public function totalAttachmentCount(): int
    {
        $count = 0;
        if (! empty($this->struk_close_shift_doc)) {
            $count++;
        }
        if (! empty($this->bukti_transfer_doc)) {
            $count++;
        }
        $count += count((array) ($this->extra_attachments ?? []));
        $count += count((array) ($this->photos ?? []));

        return $count;
    }
}
