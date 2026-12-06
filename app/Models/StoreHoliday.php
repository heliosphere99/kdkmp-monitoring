<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreHoliday extends Model
{
    protected $fillable = [
        'nama_libur',
        'tanggal_mulai',
        'tanggal_selesai',
        'disable_absensi',
        'keterangan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'disable_absensi' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function activeForDate(Carbon $date): ?self
    {
        $d = $date->toDateString();

        return self::whereDate('tanggal_mulai', '<=', $d)
            ->whereDate('tanggal_selesai', '>=', $d)
            ->orderByDesc('disable_absensi')
            ->first();
    }
}
