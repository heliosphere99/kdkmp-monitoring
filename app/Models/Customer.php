<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'nama_lengkap',
        'asal_wilayah',
        'no_whatsapp',
        'nik_encrypted',
        'nik_hash',
        'nik_masked',
        'kk_encrypted',
        'kk_masked',
        'alamat_singkat',
        'is_anggota_koperasi',
        'tanggal_bergabung',
        'nomor_anggota',
        'is_petani_erdkk',
        'nama_poktan',
        'no_reg_erdkk',
        'luas_lahan_ha',
        'kuota_pupuk_kg',
        'dokumen_petani',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_anggota_koperasi' => 'boolean',
            'is_petani_erdkk' => 'boolean',
            'is_active' => 'boolean',
            'tanggal_bergabung' => 'date',
            'luas_lahan_ha' => 'decimal:2',
            'kuota_pupuk_kg' => 'decimal:2',
            'dokumen_petani' => 'array',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
