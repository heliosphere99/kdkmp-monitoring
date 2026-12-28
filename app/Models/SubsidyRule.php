<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubsidyRule extends Model
{
    public const SCOPE_MODES = [
        'nik' => 'Per NIK',
        'kk' => 'Per KK',
        'kombinasi' => 'NIK + KK',
    ];

    public const PERIODS = [
        'harian' => 'Harian',
        'mingguan' => 'Mingguan',
        'bulanan' => 'Bulanan',
    ];

    public const PERIOD_SHORT = [
        'harian' => 'hari',
        'mingguan' => 'minggu',
        'bulanan' => 'bulan',
    ];

    protected $fillable = [
        'product_id',
        'nama_label',
        'satuan_label',
        'scope_mode',
        'limit_primary_qty',
        'limit_primary_period',
        'limit_secondary_qty',
        'limit_secondary_period',
        'external_notice',
        'external_url',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'limit_primary_qty' => 'decimal:2',
            'limit_secondary_qty' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getDisplayNameAttribute(): string
    {
        $custom = trim((string) ($this->nama_label ?? ''));

        return $custom !== '' ? $custom : (string) ($this->product?->nama ?? 'Komoditas Subsidi');
    }

    public function getDisplayUnitAttribute(): string
    {
        $custom = trim((string) ($this->satuan_label ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        return strtolower((string) ($this->product?->unit?->kode ?? 'unit'));
    }

    public function getScopeLabelAttribute(): string
    {
        return self::SCOPE_MODES[$this->scope_mode] ?? strtoupper((string) $this->scope_mode);
    }

    public function getLimitSummaryAttribute(): string
    {
        $parts = [];
        if ($this->limit_primary_qty !== null && $this->limit_primary_period) {
            $q = rtrim(rtrim(number_format((float) $this->limit_primary_qty, 2, '.', ''), '0'), '.');
            $p = self::PERIOD_SHORT[$this->limit_primary_period] ?? $this->limit_primary_period;
            $parts[] = "{$q} {$this->display_unit}/{$p}";
        }
        if ($this->limit_secondary_qty !== null && $this->limit_secondary_period) {
            $q = rtrim(rtrim(number_format((float) $this->limit_secondary_qty, 2, '.', ''), '0'), '.');
            $p = self::PERIOD_SHORT[$this->limit_secondary_period] ?? $this->limit_secondary_period;
            $parts[] = "{$q} {$this->display_unit}/{$p}";
        }

        return $parts ? implode(' · ', $parts) : 'Tanpa batas kuantitas';
    }
}
