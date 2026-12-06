<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcInspection extends Model
{
    protected $fillable = [
        'stb_id',
        'inspected_by',
        'inspected_at',
        'catatan',
        'photos',
    ];

    protected function casts(): array
    {
        return [
            'inspected_at' => 'datetime',
            'photos' => 'array',
        ];
    }

    public function stb(): BelongsTo
    {
        return $this->belongsTo(Stb::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
