<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalAgenda extends Model
{
    public const CATEGORIES = [
        'libur' => 'Hari Libur / Tutup Gerai',
        'dropping' => 'Jadwal Dropping / Pengiriman',
        'rapat_kunjungan' => 'Rapat & Kunjungan Lapangan',
        'stock_opname' => 'Jadwal Stock Opname',
        'pelaporan_keuangan' => 'Pelaporan Keuangan / Simkopdes',
        'lainnya' => 'Agenda Lainnya',
    ];

    protected $fillable = [
        'title',
        'category',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'is_closed_operational',
        'location',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_closed_operational' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Agenda';
    }
}
