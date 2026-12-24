<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SarprasAsset extends Model
{
    public const CONDITIONS = [
        'Baik',
        'Rusak Ringan',
        'Rusak Berat',
        'Dalam Perbaikan',
        'Hilang',
        'Dihapuskan',
    ];

    public const SOURCES = [
        'Agrinas',
        'Hibah Desa',
        'Pembelian Sendiri',
    ];

    protected $fillable = [
        'kode_aset',
        'category_id',
        'nama_aset',
        'tipe_aset',
        'qty',
        'merk_tipe',
        'nomor_seri_atau_plat',
        'plat_nomor_list',
        'lokasi_penempatan',
        'penanggung_jawab',
        'sumber_perolehan',
        'tanggal_perolehan',
        'nilai_perolehan',
        'kondisi_saat_ini',
        'photos',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'tanggal_perolehan' => 'date',
            'nilai_perolehan' => 'decimal:2',
            'photos' => 'array',
            'plat_nomor_list' => 'array',
        ];
    }

    public const NO_PLATE_LABEL = 'BELUM ADA PLAT';

    public static function normalizePlate(?string $raw): string
    {
        $clean = strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $raw)));
        if ($clean === '') {
            return '';
        }
        if ($clean === self::NO_PLATE_LABEL || str_contains($clean, 'BELUM ADA PLAT')) {
            return self::NO_PLATE_LABEL;
        }
        $compact = preg_replace('/\s+/', '', $clean) ?: $clean;
        if (preg_match('/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/', $compact, $m)) {
            return trim($m[1].' '.$m[2].($m[3] !== '' ? ' '.$m[3] : ''));
        }

        return mb_substr($clean, 0, 30);
    }

    /**
     * @return array<int, string>
     */
    public function effectivePlates(): array
    {
        $rawList = is_array($this->plat_nomor_list) ? $this->plat_nomor_list : [];
        $out = [];
        foreach ($rawList as $item) {
            $norm = self::normalizePlate(is_string($item) ? $item : (string) $item);
            if ($norm !== '') {
                $out[] = $norm;
            }
        }
        if ($out !== []) {
            return array_values($out);
        }

        $fallback = trim((string) ($this->nomor_seri_atau_plat ?? ''));
        if ($fallback === '') {
            return [];
        }

        $parts = preg_split('/[;,]+/', $fallback) ?: [$fallback];
        foreach ($parts as $p) {
            $norm = self::normalizePlate($p);
            if ($norm !== '') {
                $out[] = $norm;
            }
        }

        return array_values($out);
    }

    public function firstPlate(): ?string
    {
        $list = $this->effectivePlates();

        return $list[0] ?? null;
    }

    public function platesDisplayLabel(): string
    {
        $list = $this->effectivePlates();

        return $list !== [] ? implode(', ', $list) : ($this->nomor_seri_atau_plat ?: '');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(SarprasCategory::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(SarprasIncident::class, 'asset_id');
    }

    public function fuelLogs(): HasMany
    {
        return $this->hasMany(SarprasFuelLog::class, 'asset_id');
    }

    public function handoverItems(): HasMany
    {
        return $this->hasMany(SarprasHandoverItem::class, 'asset_id');
    }
}
