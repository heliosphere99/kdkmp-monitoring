<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppUpdate extends Model
{
    protected $fillable = [
        'version',
        'file_name',
        'changelog',
        'files_updated_count',
        'status',
        'error_message',
        'log_path',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'files_updated_count' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
