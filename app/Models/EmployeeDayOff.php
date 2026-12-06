<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeDayOff extends Model
{
    protected $fillable = [
        'employee_id',
        'user_id',
        'tipe',
        'hari_ke',
        'tanggal_mulai',
        'tanggal_selesai',
        'keterangan',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'hari_ke' => 'integer',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function getJadwalLabelAttribute(): string
    {
        if ($this->tipe === 'mingguan') {
            $dayName = StoreSchedule::DAYS[$this->hari_ke] ?? "Hari #{$this->hari_ke}";

            return "Rutin Setiap {$dayName}";
        }

        $start = $this->tanggal_mulai ? format_tanggal_id($this->tanggal_mulai) : '-';
        $end = $this->tanggal_selesai ? format_tanggal_id($this->tanggal_selesai) : $start;

        return $start === $end ? $start : "{$start} s/d {$end}";
    }

    public function matchesDate(Carbon $date): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->tipe === 'mingguan') {
            return (int) $this->hari_ke === (int) $date->dayOfWeekIso;
        }

        $dateStr = $date->toDateString();

        return $this->tanggal_mulai !== null
            && $this->tanggal_selesai !== null
            && $this->tanggal_mulai->toDateString() <= $dateStr
            && $this->tanggal_selesai->toDateString() >= $dateStr;
    }

    public static function activeForUserOnDate(User $user, Carbon $date): ?self
    {
        $employeeId = $user->employee?->id;
        $dayIso = $date->dayOfWeekIso;
        $dateStr = $date->toDateString();

        return self::where('is_active', true)
            ->where(function ($q) use ($user, $employeeId) {
                $q->where('user_id', $user->id);
                if ($employeeId) {
                    $q->orWhere('employee_id', $employeeId);
                }
            })
            ->where(function ($q) use ($dayIso, $dateStr) {
                $q->where(function ($m) use ($dayIso) {
                    $m->where('tipe', 'mingguan')->where('hari_ke', $dayIso);
                })->orWhere(function ($t) use ($dateStr) {
                    $t->where('tipe', 'tanggal')
                        ->whereDate('tanggal_mulai', '<=', $dateStr)
                        ->whereDate('tanggal_selesai', '>=', $dateStr);
                });
            })
            ->first();
    }
}
