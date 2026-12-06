<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Letter extends Model
{
    public const TYPES = [
        'masuk' => 'Surat Masuk',
        'keluar' => 'Surat Keluar',
    ];

    public const CATEGORIES = [
        'Biasa',
        'Penting / Segera',
        'Undangan',
        'Laporan / Permohonan',
        'PKS / Perjanjian',
        'Lainnya',
    ];

    public const FOLLOW_UP_STATUSES = [
        'Perlu Tindak Lanjut',
        'Sudah Ditindaklanjuti',
        'Arsip Saja',
    ];

    protected $fillable = [
        'type',
        'agenda_number',
        'letter_number',
        'letter_date',
        'received_or_sent_date',
        'sender_or_recipient',
        'subject',
        'category',
        'follow_up_status',
        'disposition_notes',
        'attachments',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'received_or_sent_date' => 'date',
            'attachments' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateNextAgendaNumber(string $type, ?string $referenceDate = null): string
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $ym = $referenceDate
            ? Carbon::parse($referenceDate)->format('Ym')
            : now($tz)->format('Ym');

        $prefix = ($type === 'keluar' ? 'SK' : 'SM')."-{$ym}-";

        $latest = static::query()
            ->where('agenda_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('agenda_number');

        $seq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $seq = ((int) $matches[1]) + 1;
        } else {
            $seq = static::query()->where('agenda_number', 'like', $prefix.'%')->count() + 1;
        }

        $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        while (static::query()->where('agenda_number', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
