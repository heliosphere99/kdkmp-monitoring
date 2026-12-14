<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $fillable = [
        'user_id',
        'no_pegawai',
        'jabatan',
        'is_active',
        'show_on_public_portal',
        'public_portal_sort_order',
        'tanggal_mulai_kerja',
        'nik_encrypted',
        'nik_hash',
        'nik_masked',
        'nama_lengkap',
        'jenis_kelamin',
        'agama',
        'no_whatsapp',
        'email',
        'tempat_lahir_kode',
        'tempat_lahir_nama',
        'tanggal_lahir',
        'ktp_provinsi_kode',
        'ktp_provinsi_nama',
        'ktp_kabupaten_kode',
        'ktp_kabupaten_nama',
        'ktp_kecamatan_kode',
        'ktp_kecamatan_nama',
        'ktp_kelurahan_kode',
        'ktp_kelurahan_nama',
        'ktp_alamat_detail',
        'domisili_sama_ktp',
        'domisili_provinsi_kode',
        'domisili_provinsi_nama',
        'domisili_kabupaten_kode',
        'domisili_kabupaten_nama',
        'domisili_kecamatan_kode',
        'domisili_kecamatan_nama',
        'domisili_kelurahan_kode',
        'domisili_kelurahan_nama',
        'domisili_alamat_detail',
        'foto_ktp',
        'pas_foto',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_on_public_portal' => 'boolean',
            'public_portal_sort_order' => 'integer',
            'domisili_sama_ktp' => 'boolean',
            'tanggal_mulai_kerja' => 'date',
            'tanggal_lahir' => 'date',
            'foto_ktp' => 'array',
            'pas_foto' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dayOffs(): HasMany
    {
        return $this->hasMany(EmployeeDayOff::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function getUmurTeksAttribute(): ?string
    {
        if (! $this->tanggal_lahir) {
            return null;
        }
        $refMode = config('kdkmp.age_reference_mode', 'today');
        $cutoff = config('kdkmp.age_cutoff_date');
        $refDate = ($refMode === 'cutoff' && $cutoff)
            ? Carbon::parse($cutoff)
            : Carbon::now();

        if ($this->tanggal_lahir->greaterThan($refDate)) {
            return '0 Tahun 0 Bulan';
        }
        $diff = $this->tanggal_lahir->diff($refDate);
        return "{$diff->y} Tahun {$diff->m} Bulan";
    }
}
