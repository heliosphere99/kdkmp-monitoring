<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = [
        'user_id',
        'employee_id',
        'store_schedule_id',
        'employee_day_off_id',
        'tanggal',
        'tipe',
        'lokasi_absen',
        'waktu_absen',
        'latitude',
        'longitude',
        'accuracy_meters',
        'distance_meters',
        'status_area',
        'status_ketepatan',
        'status_jadwal',
        'foto_selfie',
        'verification_hash',
        'ip_address',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'waktu_absen' => 'datetime',
            'foto_selfie' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function storeSchedule(): BelongsTo
    {
        return $this->belongsTo(StoreSchedule::class);
    }

    public function employeeDayOff(): BelongsTo
    {
        return $this->belongsTo(EmployeeDayOff::class);
    }

    public function getSelfieUrlAttribute(): ?string
    {
        $selfie = $this->foto_selfie;
        if (! is_array($selfie)) {
            return null;
        }

        $localPath = $selfie['local_path'] ?? null;
        if (is_string($localPath) && $localPath !== '' && file_exists(public_path($localPath))) {
            return asset($localPath);
        }

        $telegramFileId = $selfie['telegram_file_id'] ?? null;
        if (is_string($telegramFileId) && $telegramFileId !== '') {
            return route('absensi.media', $telegramFileId);
        }

        return null;
    }
}
