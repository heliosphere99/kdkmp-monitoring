<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarprasFuelLog extends Model
{
    public const FUEL_TYPES = [
        'Pertalite',
        'Pertamax',
        'Bio Solar',
        'Dexlite',
        'Pertamina Dex',
        'Lainnya',
    ];

    protected $fillable = [
        'asset_id',
        'plat_nomor',
        'tanggal_isi',
        'jenis_bbm',
        'keperluan',
        'liter',
        'total_biaya',
        'harga_per_liter',
        'odometer_km',
        'spbu_lokasi',
        'petugas_nama',
        'metode_bayar',
        'sumber_biaya',
        'nominal_nilai_voucher',
        'pemberi_voucher',
        'photo_struk',
        'catatan',
        'expense_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_isi' => 'datetime',
            'liter' => 'decimal:2',
            'total_biaya' => 'decimal:2',
            'harga_per_liter' => 'decimal:2',
            'odometer_km' => 'integer',
            'nominal_nilai_voucher' => 'decimal:2',
            'photo_struk' => 'array',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(SarprasAsset::class, 'asset_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(OperationalExpense::class, 'expense_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
