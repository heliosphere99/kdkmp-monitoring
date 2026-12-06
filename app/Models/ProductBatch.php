<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBatch extends Model
{
    protected $fillable = [
        'product_id',
        'supplier_id',
        'stb_id',
        'stb_item_id',
        'kode_batch',
        'expired_date',
        'qty_awal',
        'qty_sisa',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'qty_awal' => 'decimal:2',
            'qty_sisa' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stb(): BelongsTo
    {
        return $this->belongsTo(Stb::class);
    }

    public function stbItem(): BelongsTo
    {
        return $this->belongsTo(StbItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getBatchCodeAttribute(): string
    {
        return (string) $this->kode_batch;
    }

    public function getInitialQtyAttribute(): int
    {
        return (int) round((float) $this->qty_awal);
    }

    public function getRemainingQtyAttribute(): int
    {
        return (int) round((float) $this->qty_sisa);
    }

    public function remainingDays(?string $timezone = null): ?int
    {
        if (! $this->expired_date) {
            return null;
        }

        $tz = $timezone ?: (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->startOfDay();
        $exp = Carbon::parse($this->expired_date->format('Y-m-d'), $tz)->startOfDay();

        return (int) $today->diffInDays($exp, false);
    }

    public function expiryStatus(?int $threshold = null, ?string $timezone = null): string
    {
        $days = $this->remainingDays($timezone);
        if ($days === null) {
            return 'non_expired';
        }

        $limit = $threshold ?? (int) kdkmp_setting('expired_threshold_days', 30);
        if ($days < 0) {
            return 'kadaluwarsa';
        }
        if ($days <= $limit) {
            return 'mendekati';
        }

        return 'aman';
    }

    public function expiryStatusLabel(?int $threshold = null, ?string $timezone = null): string
    {
        return match ($this->expiryStatus($threshold, $timezone)) {
            'non_expired' => 'Tanpa Kedaluwarsa',
            'kadaluwarsa' => 'Sudah Kedaluwarsa',
            'mendekati' => 'Mendekati Kedaluwarsa',
            default => 'Aman',
        };
    }

    public static function generateNextBatchCode(?string $date = null): string
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $datePart = $date
            ? Carbon::parse($date)->format('Ymd')
            : Carbon::now($tz)->format('Ymd');
        $prefix = "BCH-{$datePart}-";

        $latest = self::where('kode_batch', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('kode_batch');

        $seq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        } else {
            $seq = self::where('kode_batch', 'like', $prefix.'%')->count() + 1;
        }

        $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        while (self::where('kode_batch', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
