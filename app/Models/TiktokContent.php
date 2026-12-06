<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiktokContent extends Model
{
    public const PERFORMANCE_CATEGORIES = [
        'sangat_viral' => [
            'key' => 'sangat_viral',
            'label' => 'Sangat Viral',
            'range' => '≥ 10%',
            'badge_class' => 'bg-purple-100 text-purple-800 border-purple-200',
            'description' => 'Performa luar biasa, sangat layak dijadikan pola konten utama.',
        ],
        'tinggi' => [
            'key' => 'tinggi',
            'label' => 'Tinggi',
            'range' => '5% – 9,99%',
            'badge_class' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'description' => 'Konten efektif & relevan dengan kebutuhan warga.',
        ],
        'cukup' => [
            'key' => 'cukup',
            'label' => 'Cukup',
            'range' => '2% – 4,99%',
            'badge_class' => 'bg-amber-100 text-amber-800 border-amber-200',
            'description' => 'Performa standar untuk konten pengumuman atau informasi rutin.',
        ],
        'rendah' => [
            'key' => 'rendah',
            'label' => 'Rendah',
            'range' => '< 2%',
            'badge_class' => 'bg-rose-50 text-rose-700 border-rose-200',
            'description' => 'Interaksi minim, perlu perbaikan hook awal atau ajakan tindakan (CTA).',
        ],
    ];

    public const DEFAULT_TAGS = [
        'Promo Sembako',
        'Info Pupuk Subsidi',
        'Gas LPG',
        'Produk UMKM',
        'Kegiatan Koperasi',
        'Pengumuman',
    ];

    protected $fillable = [
        'video_id',
        'tiktok_url',
        'title',
        'cover_url',
        'duration',
        'published_at',
        'author_id',
        'author_unique_id',
        'author_nickname',
        'author_avatar',
        'music_title',
        'music_author',
        'tags',
        'play_count',
        'digg_count',
        'comment_count',
        'share_count',
        'collect_count',
        'download_count',
        'previous_metrics',
        'last_synced_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration' => 'integer',
            'published_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'tags' => 'array',
            'previous_metrics' => 'array',
            'play_count' => 'integer',
            'digg_count' => 'integer',
            'comment_count' => 'integer',
            'share_count' => 'integer',
            'collect_count' => 'integer',
            'download_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function metricsSnapshot(): array
    {
        return [
            'play_count' => (int) $this->play_count,
            'digg_count' => (int) $this->digg_count,
            'comment_count' => (int) $this->comment_count,
            'share_count' => (int) $this->share_count,
            'collect_count' => (int) $this->collect_count,
            'download_count' => (int) $this->download_count,
        ];
    }

    public function metricDelta(string $metric): int
    {
        $prev = $this->previous_metrics ?? null;
        if (! is_array($prev) || ! array_key_exists($metric, $prev)) {
            return 0;
        }

        return (int) $this->{$metric} - (int) $prev[$metric];
    }

    public function getEngagementRateAttribute(): float
    {
        $views = (int) $this->play_count;
        if ($views <= 0) {
            return 0.0;
        }
        $interactions = (int) $this->digg_count
            + (int) $this->comment_count
            + (int) $this->share_count
            + (int) $this->collect_count;

        return round(($interactions / $views) * 100, 2);
    }

    public function getSaveRateAttribute(): float
    {
        $views = (int) $this->play_count;
        if ($views <= 0) {
            return 0.0;
        }

        return round(((int) $this->collect_count / $views) * 100, 2);
    }

    public function getShareRateAttribute(): float
    {
        $views = (int) $this->play_count;
        if ($views <= 0) {
            return 0.0;
        }

        return round(((int) $this->share_count / $views) * 100, 2);
    }

    public function getSaveToViewRatioAttribute(): float
    {
        return $this->save_rate;
    }

    public function getEngagementCategoryAttribute(): array
    {
        $er = $this->engagement_rate;
        if ($er >= 10.0) {
            return self::PERFORMANCE_CATEGORIES['sangat_viral'];
        }
        if ($er >= 5.0) {
            return self::PERFORMANCE_CATEGORIES['tinggi'];
        }
        if ($er >= 2.0) {
            return self::PERFORMANCE_CATEGORIES['cukup'];
        }

        return self::PERFORMANCE_CATEGORIES['rendah'];
    }

    public function scopeFilterPerformance($query, ?string $category)
    {
        $expr = 'ROUND((CASE WHEN play_count > 0 THEN ((digg_count + comment_count + share_count + collect_count) * 100.0 / play_count) ELSE 0 END), 2)';

        return match ($category) {
            'sangat_viral' => $query->whereRaw("{$expr} >= 10"),
            'tinggi' => $query->whereRaw("{$expr} >= 5 AND {$expr} < 10"),
            'cukup' => $query->whereRaw("{$expr} >= 2 AND {$expr} < 5"),
            'rendah' => $query->whereRaw("{$expr} < 2"),
            default => $query,
        };
    }

    public function getDurationFormattedAttribute(): string
    {
        $secs = max(0, (int) $this->duration);
        $mins = intdiv($secs, 60);
        $rem = $secs % 60;

        return sprintf('%02d:%02d', $mins, $rem);
    }

    public function getAuthorProfileUrlAttribute(): ?string
    {
        $handle = ltrim((string) $this->author_unique_id, '@');

        return $handle !== '' ? 'https://www.tiktok.com/@'.$handle : null;
    }

    public static function tagBadgeClass(string $tag): string
    {
        return match ($tag) {
            'Promo Sembako' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'Info Pupuk Subsidi' => 'bg-lime-100 text-lime-800 border-lime-200',
            'Gas LPG' => 'bg-sky-100 text-sky-800 border-sky-200',
            'Produk UMKM' => 'bg-amber-100 text-amber-800 border-amber-200',
            'Kegiatan Koperasi' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
            'Pengumuman' => 'bg-rose-100 text-rose-700 border-rose-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
