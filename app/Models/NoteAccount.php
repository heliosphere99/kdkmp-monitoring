<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NoteAccount extends Model
{
    public const TYPE_CATATAN = 'catatan';

    public const TYPE_AKUN = 'akun';

    public const TYPES = [
        self::TYPE_CATATAN => 'Catatan',
        self::TYPE_AKUN => 'Akun',
    ];

    protected $table = 'notes_accounts';

    protected $fillable = [
        'type',
        'title',
        'short_description',
        'username',
        'password',
        'content',
        'attachments',
        'total_attachment_size',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'attachments' => 'array',
            'total_attachment_size' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isAccount(): bool
    {
        return $this->type === self::TYPE_AKUN;
    }

    public function isNote(): bool
    {
        return $this->type === self::TYPE_CATATAN;
    }
}
