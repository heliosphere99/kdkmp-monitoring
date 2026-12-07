<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuestBook extends Model
{
    public const INSTITUTION_SUGGESTIONS = [
        'Kodim 0712/Tegal',
        'PT. Agrinas Pangan Nusantara',
        'Perum Bulog',
        'Pertamina',
        'Dinas Koperasi & UKM',
        'Pemerintah Desa',
        'Masyarakat Umum',
    ];

    protected $fillable = [
        'visit_date',
        'visit_time',
        'guest_name',
        'institution',
        'position',
        'phone',
        'purpose',
        'host_received_by',
        'notes',
        'photos',
        'total_photo_size',
        'created_by',
        'ip_address',
    ];

    protected $casts = [
        'photos' => 'array',
        'visit_date' => 'date',
        'total_photo_size' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
