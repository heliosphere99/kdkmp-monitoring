<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rack extends Model
{
    protected $fillable = [
        'code',
        'name',
        'has_side_a',
        'has_side_b',
        'levels',
        'location_detail',
        'photo_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_side_a' => 'boolean',
            'has_side_b' => 'boolean',
            'levels' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(RackItem::class)
            ->orderBy('side')
            ->orderBy('level_number')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function getSidesListAttribute(): array
    {
        $sides = [];
        if ($this->has_side_a) {
            $sides[] = 'A';
        }
        if ($this->has_side_b) {
            $sides[] = 'B';
        }

        return $sides;
    }

    public function getSidesCountAttribute(): int
    {
        return count($this->sides_list);
    }

    public function getSidesBadgeLabelAttribute(): string
    {
        if ($this->has_side_a && $this->has_side_b) {
            return '2 Sisi: A & B';
        }
        if ($this->has_side_a) {
            return '1 Sisi: Sisi A';
        }
        if ($this->has_side_b) {
            return '1 Sisi: Sisi B';
        }

        return '-';
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return file_exists(public_path($this->photo_path))
            ? asset($this->photo_path)
            : null;
    }

    public static function generateNextCode(): string
    {
        $nextNum = ((int) static::max('id')) + 1;
        do {
            $candidate = 'RAK-'.str_pad((string) $nextNum, 2, '0', STR_PAD_LEFT);
            $exists = static::where('code', $candidate)->exists();
            $nextNum++;
        } while ($exists);

        return $candidate;
    }
}
