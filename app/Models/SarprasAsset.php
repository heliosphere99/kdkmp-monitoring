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
        ];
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
}
