<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stb extends Model
{
    protected $fillable = [
        'no_stb',
        'no_do',
        'no_po',
        'tanggal_terima',
        'supplier_id',
        'received_by',
        'catatan',
        'photos',
        'qc_status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terima' => 'datetime',
            'photos' => 'array',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StbItem::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QcInspection::class);
    }
}
