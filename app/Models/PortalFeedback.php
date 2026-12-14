<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalFeedback extends Model
{
    public const CATEGORIES = ['Kritik', 'Saran', 'Pertanyaan'];

    protected $table = 'portal_feedbacks';

    protected $fillable = [
        'name',
        'email',
        'category',
        'message',
        'ip_address',
        'is_read',
        'read_at',
        'read_by',
        'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }
}
