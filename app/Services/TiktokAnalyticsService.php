<?php

namespace App\Services;

use App\Models\TiktokContent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TiktokAnalyticsService
{
    public function fetchVideoData(string $url): array
    {
        $cleanUrl = trim($url);
        if ($cleanUrl === '') {
            throw new RuntimeException('URL video TikTok wajib diisi.');
        }

        $response = Http::timeout(15)->get('https://www.tikwm.com/api/', [
            'url' => $cleanUrl,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('API TikWM tidak merespons (HTTP '.$response->status().'). Anda dapat menggunakan input manual sementara.');
        }

        $json = $response->json();
        if (! is_array($json) || ($json['code'] ?? -1) !== 0 || empty($json['data']['id'])) {
            $msg = is_array($json) ? ($json['msg'] ?? 'Data video TikTok tidak ditemukan.') : 'Respons API TikWM tidak valid.';
            throw new RuntimeException('Gagal menarik data TikTok: '.$msg);
        }

        return $json['data'];
    }

    public function syncFromUrl(string $url, array $tags = [], ?int $userId = null): TiktokContent
    {
        $data = $this->fetchVideoData($url);
        $videoId = (string) $data['id'];
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');

        $existing = TiktokContent::where('video_id', $videoId)->first();
        $previousMetrics = $existing?->metricsSnapshot();

        $mergedTags = ! empty($tags)
            ? array_values(array_unique(array_filter(array_map('trim', $tags))))
            : ($existing?->tags ?? []);

        $publishedAt = ! empty($data['create_time'])
            ? Carbon::createFromTimestamp((int) $data['create_time'], $tz)
            : $existing?->published_at;

        return TiktokContent::updateOrCreate(
            ['video_id' => $videoId],
            [
                'tiktok_url' => trim($url),
                'title' => $data['title'] ?? $existing?->title,
                'cover_url' => $data['cover'] ?? ($data['origin_cover'] ?? $existing?->cover_url),
                'duration' => (int) ($data['duration'] ?? 0),
                'published_at' => $publishedAt,
                'author_id' => isset($data['author']['id']) ? (string) $data['author']['id'] : $existing?->author_id,
                'author_unique_id' => $data['author']['unique_id'] ?? $existing?->author_unique_id,
                'author_nickname' => $data['author']['nickname'] ?? $existing?->author_nickname,
                'author_avatar' => $data['author']['avatar'] ?? $existing?->author_avatar,
                'music_title' => $data['music_info']['title'] ?? $existing?->music_title,
                'music_author' => $data['music_info']['author'] ?? $existing?->music_author,
                'tags' => $mergedTags,
                'play_count' => (int) ($data['play_count'] ?? 0),
                'digg_count' => (int) ($data['digg_count'] ?? 0),
                'comment_count' => (int) ($data['comment_count'] ?? 0),
                'share_count' => (int) ($data['share_count'] ?? 0),
                'collect_count' => (int) ($data['collect_count'] ?? 0),
                'download_count' => (int) ($data['download_count'] ?? 0),
                'previous_metrics' => $previousMetrics,
                'last_synced_at' => now(),
                'created_by' => $existing?->created_by ?? $userId,
            ]
        );
    }

    public function refreshContent(TiktokContent $content): TiktokContent
    {
        return $this->syncFromUrl($content->tiktok_url, $content->tags ?? [], $content->created_by);
    }

    public function normalizeTags(array $selectedTags = [], ?string $customTags = null): array
    {
        $custom = collect(explode(',', (string) $customTags))
            ->map(fn (string $t) => trim($t))
            ->filter();

        return collect($selectedTags)
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->merge($custom)
            ->unique()
            ->values()
            ->all();
    }

    public function resolveStreamUrl(TiktokContent $content): string
    {
        $sourceUrl = trim((string) ($content->tiktok_url ?? ''));
        if ($sourceUrl === '' && ! empty($content->video_id) && ! str_starts_with((string) $content->video_id, 'MAN-')) {
            $sourceUrl = 'https://www.tiktok.com/@tiktok/video/'.$content->video_id;
        }

        if ($sourceUrl === '') {
            throw new RuntimeException('URL sumber video TikTok tidak tersedia.');
        }

        return Cache::remember("tiktok_stream_url_{$content->id}", now()->addMinutes(10), function () use ($sourceUrl) {
            $data = $this->fetchVideoData($sourceUrl);
            $mp4Url = trim((string) ($data['play'] ?? ($data['hdplay'] ?? ($data['wmplay'] ?? ''))));

            if ($mp4Url === '') {
                throw new RuntimeException('Link file MP4 video tidak tersedia dari TikWM API.');
            }

            if (str_starts_with($mp4Url, '/')) {
                $mp4Url = 'https://www.tikwm.com'.$mp4Url;
            }

            if (! preg_match('#^https?://#i', $mp4Url)) {
                throw new RuntimeException('Format URL stream MP4 TikTok tidak valid.');
            }

            return $mp4Url;
        });
    }

    public function extractVideoIdFromUrl(string $url): ?string
    {
        if (preg_match('/\/video\/(\d+)/', $url, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
