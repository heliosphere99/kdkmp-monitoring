<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalReport extends Model
{
    public const CATEGORIES = [
        'Pupuk Subsidi',
        'Gas LPG / Pertamina',
        'Agrinas',
        'Kodim / Instansi',
        'Instansi / Dinas',
        'Lainnya',
    ];

    protected $fillable = [
        'judul',
        'url',
        'kategori',
        'deskripsi',
        'pic_nama',
        'pic_wa',
        'urutan',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getWaUrlAttribute(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->pic_wa);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }
}
