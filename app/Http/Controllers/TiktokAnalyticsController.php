<?php

namespace App\Http\Controllers;

use App\Exports\TiktokContentExport;
use App\Models\Employee;
use App\Models\TiktokContent;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\TiktokAnalyticsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class TiktokAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->extractFilters($request);
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $baseFiltered = $this->buildFilteredQuery($filters);
        $allMatching = (clone $baseFiltered)->get();
        $kpi = $this->computeKpi($allMatching);

        $contents = $baseFiltered->paginate($perPage)->withQueryString();

        // Profil akun terbaru/utama
        $profileSource = TiktokContent::query()
            ->where(function ($q) {
                $q->whereNotNull('author_unique_id')->orWhereNotNull('author_nickname');
            })
            ->orderByDesc('last_synced_at')
            ->orderByDesc('id')
            ->first();

        $latestSyncAt = TiktokContent::max('last_synced_at');
        $refreshTargets = TiktokContent::query()
            ->orderByDesc('id')
            ->get(['id', 'video_id', 'title'])
            ->map(fn ($item) => [
                'id' => $item->id,
                'title' => Str::limit((string) ($item->title ?: $item->video_id), 45),
                'url' => route('analisis-tiktok.refresh', $item),
            ])
            ->values();

        $usedTags = TiktokContent::query()
            ->whereNotNull('tags')
            ->pluck('tags')
            ->flatten()
            ->filter()
            ->unique()
            ->values();
        $availableTags = collect(TiktokContent::DEFAULT_TAGS)
            ->merge($usedTags)
            ->unique()
            ->values();

        return view('tiktok.index', compact(
            'contents',
            'filters',
            'perPage',
            'kpi',
            'profileSource',
            'latestSyncAt',
            'refreshTargets',
            'availableTags'
        ));
    }

    public function store(Request $request, TiktokAnalyticsService $service)
    {
        $validated = $request->validate([
            'tiktok_url' => ['required', 'url', 'max:500'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:60'],
            'custom_tags' => ['nullable', 'string', 'max:200'],
        ], [
            'tiktok_url.required' => 'URL video TikTok wajib diisi.',
            'tiktok_url.url' => 'Format URL video TikTok tidak valid.',
        ]);

        $tags = $service->normalizeTags((array) ($validated['tags'] ?? []), $validated['custom_tags'] ?? null);

        try {
            $content = $service->syncFromUrl($validated['tiktok_url'], $tags, $request->user()?->id);
        } catch (Throwable $e) {
            return back()
                ->withInput()
                ->with('open_manual_tiktok', true)
                ->withErrors(['tiktok_url' => $e->getMessage()]);
        }

        return redirect()
            ->route('analisis-tiktok.index')
            ->with('success', 'Data konten TikTok berhasil ditarik & diperbarui (ID: '.$content->video_id.').');
    }

    public function storeManual(Request $request, TiktokAnalyticsService $service)
    {
        $validated = $request->validate([
            'tiktok_url' => ['required', 'url', 'max:500'],
            'video_id' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:1000'],
            'author_unique_id' => ['nullable', 'string', 'max:120'],
            'author_nickname' => ['nullable', 'string', 'max:160'],
            'published_at' => ['nullable', 'date'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'cover_url' => ['nullable', 'url', 'max:1000'],
            'music_title' => ['nullable', 'string', 'max:255'],
            'play_count' => ['nullable', 'integer', 'min:0'],
            'digg_count' => ['nullable', 'integer', 'min:0'],
            'comment_count' => ['nullable', 'integer', 'min:0'],
            'share_count' => ['nullable', 'integer', 'min:0'],
            'collect_count' => ['nullable', 'integer', 'min:0'],
            'download_count' => ['nullable', 'integer', 'min:0'],
            'tags' => ['nullable', 'array'],
            'custom_tags' => ['nullable', 'string', 'max:200'],
        ], [
            'tiktok_url.required' => 'URL TikTok wajib diisi.',
            'title.required' => 'Judul / caption video wajib diisi.',
        ]);

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $videoId = trim((string) ($validated['video_id'] ?? ''))
            ?: ($service->extractVideoIdFromUrl($validated['tiktok_url']) ?: 'MAN-'.now()->format('YmdHis').'-'.random_int(100, 999));

        $existing = TiktokContent::where('video_id', $videoId)->first();
        $tags = $service->normalizeTags((array) ($validated['tags'] ?? []), $validated['custom_tags'] ?? null);

        TiktokContent::updateOrCreate(
            ['video_id' => $videoId],
            [
                'tiktok_url' => trim($validated['tiktok_url']),
                'title' => trim($validated['title']),
                'cover_url' => $validated['cover_url'] ?? $existing?->cover_url,
                'duration' => (int) ($validated['duration'] ?? 0),
                'published_at' => ! empty($validated['published_at'])
                    ? Carbon::parse($validated['published_at'], $tz)
                    : ($existing?->published_at ?? now($tz)),
                'author_unique_id' => ltrim(trim((string) ($validated['author_unique_id'] ?? '')), '@') ?: $existing?->author_unique_id,
                'author_nickname' => trim((string) ($validated['author_nickname'] ?? '')) ?: $existing?->author_nickname,
                'music_title' => trim((string) ($validated['music_title'] ?? '')) ?: $existing?->music_title,
                'tags' => ! empty($tags) ? $tags : ($existing?->tags ?? []),
                'play_count' => (int) ($validated['play_count'] ?? 0),
                'digg_count' => (int) ($validated['digg_count'] ?? 0),
                'comment_count' => (int) ($validated['comment_count'] ?? 0),
                'share_count' => (int) ($validated['share_count'] ?? 0),
                'collect_count' => (int) ($validated['collect_count'] ?? 0),
                'download_count' => (int) ($validated['download_count'] ?? 0),
                'previous_metrics' => $existing?->metricsSnapshot(),
                'last_synced_at' => now(),
                'created_by' => $existing?->created_by ?? $request->user()?->id,
            ]
        );

        return redirect()
            ->route('analisis-tiktok.index')
            ->with('success', 'Data konten TikTok manual berhasil disimpan.');
    }

    public function refreshSingle(Request $request, TiktokContent $tiktokContent, TiktokAnalyticsService $service)
    {
        try {
            $updated = $service->refreshContent($tiktokContent);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'id' => $tiktokContent->id,
                    'message' => $e->getMessage(),
                ], 502);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $updated->id,
                'video_id' => $updated->video_id,
                'play_count' => $updated->play_count,
                'digg_count' => $updated->digg_count,
                'comment_count' => $updated->comment_count,
                'share_count' => $updated->share_count,
                'collect_count' => $updated->collect_count,
                'engagement_rate' => $updated->engagement_rate,
            ]);
        }

        return back()->with('success', 'Statistik konten '.$updated->video_id.' berhasil diperbarui.');
    }

    public function streamVideo(Request $request, TiktokContent $tiktokContent, TiktokAnalyticsService $service)
    {
        try {
            $mp4Url = $service->resolveStreamUrl($tiktokContent);
            $requestHeaders = [
                'User-Agent' => 'Mozilla/5.0 (compatible; KDKMP-Monitoring/1.0)',
            ];
            if ($request->hasHeader('Range')) {
                $requestHeaders['Range'] = (string) $request->header('Range');
            }

            $upstream = Http::withHeaders($requestHeaders)
                ->withOptions(['stream' => true])
                ->timeout(30)
                ->get($mp4Url);

            if (! $upstream->successful() && $upstream->status() !== 206) {
                Cache::forget("tiktok_stream_url_{$tiktokContent->id}");
                abort(502, 'Gagal mem-proxy aliran video MP4 dari server sumber.');
            }

            $psrBody = $upstream->toPsrResponse()->getBody();
            $statusCode = $upstream->status() === 206 ? 206 : 200;
            $safeId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $tiktokContent->video_id) ?: (string) $tiktokContent->id;

            $headers = [
                'Content-Type' => $upstream->header('Content-Type') ?: 'video/mp4',
                'Accept-Ranges' => $upstream->header('Accept-Ranges') ?: 'bytes',
                'Content-Disposition' => 'inline; filename="tiktok-'.$safeId.'.mp4"',
                'Cache-Control' => 'private, max-age=600',
            ];

            if ($contentLength = $upstream->header('Content-Length')) {
                $headers['Content-Length'] = $contentLength;
            }
            if ($contentRange = $upstream->header('Content-Range')) {
                $headers['Content-Range'] = $contentRange;
            }

            return response()->stream(function () use ($psrBody) {
                while (! $psrBody->eof()) {
                    echo $psrBody->read(65536);
                    if (function_exists('flush')) {
                        @flush();
                    }
                }
                $psrBody->close();
            }, $statusCode, $headers);
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            abort(502, $e->getMessage());
        }
    }

    public function destroy(TiktokContent $tiktokContent)
    {
        $tiktokContent->delete();

        return back()->with('success', 'Data konten TikTok berhasil dihapus.');
    }

    public function printA4(Request $request, DynamicConfigService $configService)
    {
        $filters = $this->extractFilters($request);
        $contents = $this->buildFilteredQuery($filters)->get();
        $kpi = $this->computeKpi($contents);
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $managerName = $this->resolveManagerName();

        return view('tiktok.print', array_merge($configService->kopSuratWebData(), compact(
            'filters',
            'contents',
            'kpi',
            'printedAt',
            'managerName'
        )));
    }

    public function exportExcel(Request $request)
    {
        $filters = $this->extractFilters($request);
        $contents = $this->buildFilteredQuery($filters)->get();
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        $parts = [];
        if ($filters['tag'] !== '') {
            $parts[] = 'Tag: '.$filters['tag'];
        }
        if ($filters['er_category'] !== '') {
            $catLabel = TiktokContent::PERFORMANCE_CATEGORIES[$filters['er_category']]['label'] ?? $filters['er_category'];
            $parts[] = 'Performa ER: '.$catLabel;
        }
        if ($filters['start_date'] || $filters['end_date']) {
            $parts[] = ($filters['start_date'] ?: '...').' s/d '.($filters['end_date'] ?: '...');
        }
        if ($filters['q'] !== '') {
            $parts[] = 'Cari: '.$filters['q'];
        }
        $summary = empty($parts) ? 'Semua Konten' : implode(' | ', $parts);
        $filename = 'Analisis-Konten-TikTok-'.now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('Ymd-His').'.xlsx';

        return (new TiktokContentExport($contents, $summary, $printedAt))->download($filename);
    }

    protected function extractFilters(Request $request): array
    {
        $allowedSorts = ['terbaru', 'views', 'likes', 'saves', 'engagement'];
        $sort = (string) $request->input('sort', 'terbaru');
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'terbaru';
        }

        $erCategory = (string) $request->input('er_category', '');
        if (! in_array($erCategory, ['sangat_viral', 'tinggi', 'cukup', 'rendah'], true)) {
            $erCategory = '';
        }

        return [
            'q' => trim((string) $request->input('q', '')),
            'tag' => trim((string) $request->input('tag', '')),
            'er_category' => $erCategory,
            'start_date' => trim((string) $request->input('start_date', '')),
            'end_date' => trim((string) $request->input('end_date', '')),
            'sort' => $sort,
        ];
    }

    protected function buildFilteredQuery(array $filters): Builder
    {
        $query = TiktokContent::query();

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('video_id', 'like', "%{$q}%")
                    ->orWhere('author_unique_id', 'like', "%{$q}%")
                    ->orWhere('author_nickname', 'like', "%{$q}%")
                    ->orWhere('music_title', 'like', "%{$q}%");
            });
        }

        if ($filters['tag'] !== '') {
            $query->whereJsonContains('tags', $filters['tag']);
        }

        if ($filters['er_category'] !== '') {
            $query->filterPerformance($filters['er_category']);
        }

        if ($filters['start_date'] !== '') {
            $query->whereDate('published_at', '>=', $filters['start_date']);
        }
        if ($filters['end_date'] !== '') {
            $query->whereDate('published_at', '<=', $filters['end_date']);
        }

        match ($filters['sort']) {
            'views' => $query->orderByDesc('play_count')->orderByDesc('id'),
            'likes' => $query->orderByDesc('digg_count')->orderByDesc('id'),
            'saves' => $query->orderByDesc('collect_count')->orderByDesc('id'),
            'engagement' => $query->orderByRaw('(CASE WHEN play_count > 0 THEN ((digg_count + comment_count + share_count + collect_count) * 1.0 / play_count) ELSE 0 END) DESC')
                ->orderByDesc('play_count'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        return $query;
    }

    protected function computeKpi($collection): array
    {
        $totalViews = (int) $collection->sum('play_count');
        $totalLikes = (int) $collection->sum('digg_count');
        $totalComments = (int) $collection->sum('comment_count');
        $totalShares = (int) $collection->sum('share_count');
        $totalSaves = (int) $collection->sum('collect_count');
        $count = $collection->count();
        $avgEng = $count > 0
            ? round($collection->avg(fn (TiktokContent $c) => $c->engagement_rate), 2)
            : 0.0;

        return [
            'total_contents' => $count,
            'total_views' => $totalViews,
            'total_likes' => $totalLikes,
            'total_comments' => $totalComments,
            'total_shares' => $totalShares,
            'total_comments_shares' => $totalComments + $totalShares,
            'total_saves' => $totalSaves,
            'avg_engagement' => $avgEng,
        ];
    }

    protected function resolveManagerName(): ?string
    {
        $fromEmployee = Employee::query()
            ->where('jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('nama_lengkap')
            ?: Employee::query()
                ->where('jabatan', 'Manajer')
                ->orderBy('id')
                ->value('nama_lengkap');

        if (! empty($fromEmployee)) {
            return (string) $fromEmployee;
        }

        $fromUser = User::query()
            ->where('role_jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('name')
            ?: User::query()
                ->where('role_jabatan', 'Manajer')
                ->orderBy('id')
                ->value('name');

        return $fromUser ? (string) $fromUser : (kdkmp_setting('nama_ketua') ?: null);
    }
}
