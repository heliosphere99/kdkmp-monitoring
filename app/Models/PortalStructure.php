<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalStructure extends Model
{
    public const GROUP_PENGAWAS = 'pengawas';

    public const GROUP_PENGURUS = 'pengurus';

    public const GROUPS = [
        self::GROUP_PENGAWAS => 'Pengawas',
        self::GROUP_PENGURUS => 'Pengurus',
    ];

    protected $fillable = [
        'name',
        'position',
        'group_type',
        'sort_order',
        'photo_file_id',
        'photo_message_id',
        'photo_chat_id',
        'photo_size',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'photo_size' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
