<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreSchedule extends Model
{
    public const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    protected $fillable = [
        'day_of_week',
        'day_name',
        'is_open',
        'open_time',
        'close_time',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_open' => 'boolean',
        ];
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public static function ensureDefaults(): void
    {
        if (self::count() >= 7) {
            return;
        }
        $open = (string) kdkmp_setting('jam_masuk_standar', '08:00');
        $close = (string) kdkmp_setting('jam_pulang_standar', '17:00');
        foreach (self::DAYS as $num => $name) {
            self::firstOrCreate(
                ['day_of_week' => $num],
                [
                    'day_name' => $name,
                    'is_open' => true,
                    'open_time' => $open,
                    'close_time' => $close,
                ]
            );
        }
    }

    public static function forDate(Carbon $date): ?self
    {
        self::ensureDefaults();

        return self::where('day_of_week', $date->dayOfWeekIso)->first();
    }
}
