<?php

namespace App\Http\Controllers;

use App\Models\PortalArticle;
use App\Services\ActivityLogger;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PortalArticleController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = PortalArticle::query()->with(['creator', 'updater']);
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('excerpt', 'like', "%{$q}%");
            });
        }
        if (in_array($status, [PortalArticle::STATUS_DRAFT, PortalArticle::STATUS_PUBLISHED], true)) {
            $query->where('status', $status);
        }

        $articles = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('portal.admin.articles.index', compact('articles', 'q', 'status'));
    }

    public function create()
    {
        $article = new PortalArticle([
            'status' => PortalArticle::STATUS_DRAFT,
            'attachments' => [],
        ]);

        return view('portal.admin.articles.form', [
            'mode' => 'create',
            'article' => $article,
        ]);
    }

    public function edit(Request $request, PortalArticle $article)
    {
        if ($article->content) {
            $article->content = $this->normalizePortalMediaUrls((string) $article->content);
        }

        return view('portal.admin.articles.form', [
            'mode' => 'edit',
            'article' => $article,
        ]);
    }

    public function uploadImage(Request $request, HybridMediaService $media)
    {
        abort_unless(
            kdkmp_can('portal', 'can_create') || kdkmp_can('portal', 'can_edit'),
            403,
            'Anda tidak memiliki hak mengunggah gambar artikel.'
        );

        $request->validate([
            'upload' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:15360'],
        ]);

        if (! $media->isTelegramConfigured()) {
            return response()->json([
                'error' => ['message' => 'Bot Token dan Chat ID Telegram wajib diatur di Master Pengaturan → Telegram.'],
            ], 422);
        }

        $file = $request->file('upload');
        $rawBinary = @file_get_contents($file->getRealPath());
        if ($rawBinary === false || $rawBinary === '') {
            return response()->json(['error' => ['message' => 'Gagal membaca berkas gambar.']], 422);
        }

        $compressed = $media->compressImageToMaxBytes($rawBinary, 1048576, 1280);
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $userName = $request->user()?->name ?? 'Admin';
        $caption = "ARTIKEL PORTAL KDKMP • Oleh: {$userName} • Waktu: ".$nowTz->format('d/m/Y H:i').' WIB';
        $filename = 'artikel_'.$nowTz->format('Ymd_His').'_'.Str::random(6).'.jpg';

        try {
            $tg = $media->uploadBinaryPhotoToTelegram($compressed, $filename, $caption);
        } catch (Throwable $e) {
            return response()->json(['error' => ['message' => $e->getMessage()]], 422);
        }

        $uploadedAt = $nowTz->toDateTimeString();
        $meta = [
            'file_id' => $tg['file_id'],
            'message_id' => $tg['message_id'],
            'file_size' => (int) ($tg['file_size'] ?? strlen($compressed)),
            'chat_id' => $tg['chat_id'],
            'uploaded_at' => $uploadedAt,
        ];

        Cache::put('portal_art_tg_temp_media:'.$tg['file_id'], $meta, now()->addHours(12));

        $proxyUrl = (string) (parse_url(route('portal.media', ['fileId' => $tg['file_id']]), PHP_URL_PATH)
            ?: '/portal/media/'.$tg['file_id']);

        return response()->json([
            'url' => $proxyUrl,
            'file_id' => $meta['file_id'],
            'message_id' => $meta['message_id'],
            'file_size' => $meta['file_size'],
            'chat_id' => $meta['chat_id'],
            'uploaded_at' => $uploadedAt,
        ]);
    }

    public function deleteImage(Request $request, HybridMediaService $media)
    {
        abort_unless(
            kdkmp_can('portal', 'can_create') || kdkmp_can('portal', 'can_edit'),
            403,
            'Anda tidak memiliki hak menghapus gambar artikel.'
        );

        $rawContent = trim((string) $request->getContent());
        $jsonPayload = $rawContent !== '' ? json_decode($rawContent, true) : null;
        $input = is_array($jsonPayload) ? array_merge($request->all(), $jsonPayload) : $request->all();

        $articleId = ! empty($input['article_id']) ? (int) $input['article_id'] : null;
        $article = $articleId ? PortalArticle::find($articleId) : null;

        $targets = [];
        $itemsInput = $input['items'] ?? null;
        if (! is_array($itemsInput) && ! empty($input['items_json']) && is_string($input['items_json'])) {
            $decodedItems = json_decode($input['items_json'], true);
            if (is_array($decodedItems)) {
                $itemsInput = $decodedItems;
            }
        }
        if (is_array($itemsInput) && ! empty($itemsInput)) {
            foreach ($itemsInput as $row) {
                if (is_array($row) && (! empty($row['file_id']) || ! empty($row['message_id']))) {
                    $targets[] = $row;
                }
            }
        } elseif (! empty($input['file_id']) || ! empty($input['message_id'])) {
            $targets[] = [
                'file_id' => $input['file_id'] ?? null,
                'message_id' => $input['message_id'] ?? null,
                'chat_id' => $input['chat_id'] ?? null,
            ];
        }

        $deletedCount = 0;
        $deletedFileIds = [];

        foreach ($targets as $target) {
            $fileId = trim((string) ($target['file_id'] ?? ''));
            $messageId = ! empty($target['message_id']) ? (int) $target['message_id'] : null;
            $chatId = ! empty($target['chat_id']) ? trim((string) $target['chat_id']) : null;

            if ($fileId !== '' && (! $messageId || ! $chatId)) {
                $fromArticle = collect((array) ($article?->attachments ?? []))->firstWhere('file_id', $fileId);
                $fromCache = Cache::get('portal_art_tg_temp_media:'.$fileId);
                $resolved = is_array($fromArticle) ? $fromArticle : (is_array($fromCache) ? $fromCache : null);

                if (! $resolved) {
                    $other = PortalArticle::query()->where('attachments', 'like', '%'.$fileId.'%')->first(['id', 'attachments']);
                    $resolved = collect((array) ($other?->attachments ?? []))->firstWhere('file_id', $fileId);
                }

                if (is_array($resolved)) {
                    $messageId = $messageId ?: (! empty($resolved['message_id']) ? (int) $resolved['message_id'] : null);
                    $chatId = $chatId ?: (! empty($resolved['chat_id']) ? (string) $resolved['chat_id'] : null);
                }
            }

            if ($messageId) {
                try {
                    $media->deleteTelegramMessage($chatId, $messageId);
                } catch (Throwable $e) {
                    $this->safeLogWarning('Gagal menghapus gambar artikel di Telegram Cloud: '.$e->getMessage());
                }
            }

            if ($fileId !== '') {
                Cache::forget('portal_art_tg_temp_media:'.$fileId);
                $deletedFileIds[] = $fileId;
            }
            $deletedCount++;
        }

        if ($article && ! empty($deletedFileIds)) {
            $remaining = array_values(array_filter(
                (array) ($article->attachments ?? []),
                fn ($att) => is_array($att) && ! in_array((string) ($att['file_id'] ?? ''), $deletedFileIds, true)
            ));
            $article->attachments = $remaining;
            $article->total_attachment_size = array_sum(array_map(
                fn ($att) => (int) ($att['file_size'] ?? 0),
                $remaining
            ));
            $article->save();
        }

        return response()->json([
            'ok' => true,
            'deleted_count' => $deletedCount,
            'deleted_file_ids' => $deletedFileIds,
        ]);
    }

    public function store(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:220'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['nullable', 'string', 'max:500000'],
            'status' => ['required', 'in:draft,published'],
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'attachments_json' => ['nullable', 'string', 'max:500000'],
        ]);

        $title = trim($data['title']);
        $slug = $this->generateUniqueSlug($title);
        $sanitizedContent = $this->sanitizeRichHtml((string) ($data['content'] ?? ''));
        $submittedAttachments = $this->decodeAttachmentsJson($request->input('attachments_json'));
        $synced = $this->reconcileAttachmentsAndCleanup($sanitizedContent, [], $submittedAttachments, $media);

        $thumbTg = null;
        if ($request->hasFile('thumbnail')) {
            $raw = @file_get_contents($request->file('thumbnail')->getRealPath());
            if ($raw) {
                $compressed = $media->compressImageToMaxBytes($raw, 1048576, 1280);
                $thumbTg = $media->uploadBinaryPhotoToTelegram(
                    $compressed,
                    'thumb_'.now('Asia/Jakarta')->format('Ymd_His').'_'.Str::random(5).'.jpg',
                    "THUMBNAIL ARTIKEL PORTAL KDKMP • {$title}"
                );
            }
        }

        $article = PortalArticle::create([
            'title' => $title,
            'slug' => $slug,
            'thumbnail_file_id' => $thumbTg['file_id'] ?? null,
            'thumbnail_message_id' => $thumbTg['message_id'] ?? null,
            'thumbnail_chat_id' => $thumbTg['chat_id'] ?? null,
            'thumbnail_size' => (int) ($thumbTg['file_size'] ?? 0),
            'excerpt' => trim((string) ($data['excerpt'] ?? '')) ?: null,
            'content' => $sanitizedContent,
            'attachments' => $synced['attachments'],
            'total_attachment_size' => $synced['total_size'],
            'status' => $data['status'],
            'published_at' => $data['status'] === PortalArticle::STATUS_PUBLISHED ? now() : null,
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        ActivityLogger::log('TAMBAH_PORTAL_ARTIKEL', 'Portal & Beranda', "Menambahkan Artikel \"{$article->title}\" ({$article->status})", $request->user(), $request);

        return redirect()->route('portal.articles.index')->with('success', "Artikel \"{$article->title}\" berhasil disimpan.");
    }

    public function update(Request $request, PortalArticle $article, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:220'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['nullable', 'string', 'max:500000'],
            'status' => ['required', 'in:draft,published'],
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'attachments_json' => ['nullable', 'string', 'max:500000'],
        ]);

        $title = trim($data['title']);
        $slug = $article->title === $title ? $article->slug : $this->generateUniqueSlug($title, $article->id);
        $sanitizedContent = $this->sanitizeRichHtml((string) ($data['content'] ?? ''));
        $oldAttachments = is_array($article->attachments) ? $article->attachments : [];
        $submittedAttachments = $this->decodeAttachmentsJson($request->input('attachments_json'));
        $synced = $this->reconcileAttachmentsAndCleanup($sanitizedContent, $oldAttachments, $submittedAttachments, $media);

        $payload = [
            'title' => $title,
            'slug' => $slug,
            'excerpt' => trim((string) ($data['excerpt'] ?? '')) ?: null,
            'content' => $sanitizedContent,
            'attachments' => $synced['attachments'],
            'total_attachment_size' => $synced['total_size'],
            'status' => $data['status'],
            'updated_by' => $request->user()?->id,
        ];

        if ($data['status'] === PortalArticle::STATUS_PUBLISHED && ! $article->published_at) {
            $payload['published_at'] = now();
        }

        if ($request->hasFile('thumbnail')) {
            $raw = @file_get_contents($request->file('thumbnail')->getRealPath());
            if ($raw) {
                $compressed = $media->compressImageToMaxBytes($raw, 1048576, 1280);
                $thumbTg = $media->uploadBinaryPhotoToTelegram(
                    $compressed,
                    'thumb_'.now('Asia/Jakarta')->format('Ymd_His').'_'.Str::random(5).'.jpg',
                    "THUMBNAIL ARTIKEL PORTAL KDKMP (REVISI) • {$title}"
                );
                if ($article->thumbnail_message_id) {
                    $media->deleteTelegramMessage($article->thumbnail_chat_id, (int) $article->thumbnail_message_id);
                }
                $payload['thumbnail_file_id'] = $thumbTg['file_id'];
                $payload['thumbnail_message_id'] = $thumbTg['message_id'];
                $payload['thumbnail_chat_id'] = $thumbTg['chat_id'];
                $payload['thumbnail_size'] = (int) ($thumbTg['file_size'] ?? 0);
            }
        }

        $article->update($payload);

        ActivityLogger::log('EDIT_PORTAL_ARTIKEL', 'Portal & Beranda', "Memperbarui Artikel \"{$article->title}\"", $request->user(), $request);

        return redirect()->route('portal.articles.index')->with('success', "Artikel \"{$article->title}\" berhasil diperbarui.");
    }

    public function toggleStatus(PortalArticle $article)
    {
        $next = $article->isPublished() ? PortalArticle::STATUS_DRAFT : PortalArticle::STATUS_PUBLISHED;
        $payload = ['status' => $next];
        if ($next === PortalArticle::STATUS_PUBLISHED && ! $article->published_at) {
            $payload['published_at'] = now();
        }
        $article->update($payload);

        return back()->with('success', "Status artikel \"{$article->title}\" diubah ke ".strtoupper($next).'.');
    }

    public function destroy(Request $request, PortalArticle $article, HybridMediaService $media)
    {
        $title = $article->title;

        if ($article->thumbnail_message_id) {
            try {
                $media->deleteTelegramMessage($article->thumbnail_chat_id, (int) $article->thumbnail_message_id);
            } catch (Throwable $e) {
                $this->safeLogWarning('Gagal menghapus thumbnail artikel di Telegram: '.$e->getMessage());
            }
        }

        $byFileId = [];
        foreach ((array) ($article->attachments ?? []) as $att) {
            if (is_array($att) && ! empty($att['file_id'])) {
                $byFileId[(string) $att['file_id']] = $att;
            }
        }
        foreach ($this->extractPortalMediaFileIds((string) ($article->content ?? '')) as $fid) {
            if (! isset($byFileId[$fid])) {
                $cached = Cache::get('portal_art_tg_temp_media:'.$fid);
                $byFileId[$fid] = is_array($cached) ? $cached : ['file_id' => $fid];
            }
        }

        foreach ($byFileId as $fid => $att) {
            $msgId = ! empty($att['message_id']) ? (int) $att['message_id'] : null;
            $chatId = ! empty($att['chat_id']) ? (string) $att['chat_id'] : null;
            if ($msgId) {
                try {
                    $media->deleteTelegramMessage($chatId, $msgId);
                } catch (Throwable $e) {
                    $this->safeLogWarning('Gagal menghapus gambar inline artikel di Telegram: '.$e->getMessage());
                }
            }
            Cache::forget('portal_art_tg_temp_media:'.$fid);
        }

        $article->delete();

        ActivityLogger::log('HAPUS_PORTAL_ARTIKEL', 'Portal & Beranda', "Menghapus Artikel \"{$title}\"", $request->user(), $request);

        return redirect()->route('portal.articles.index')->with('success', "Artikel \"{$title}\" beserta gambar di Telegram berhasil dihapus.");
    }

    private function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'artikel-kdkmp';
        $slug = $base;
        $counter = 2;

        while (
            PortalArticle::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * @param  array<int, array<string, mixed>>  $oldAttachments
     * @param  array<int, array<string, mixed>>  $submittedAttachments
     * @return array{attachments: array<int, array<string, mixed>>, total_size: int}
     */
    private function reconcileAttachmentsAndCleanup(
        ?string $sanitizedHtml,
        array $oldAttachments,
        array $submittedAttachments,
        HybridMediaService $media
    ): array {
        $usedFileIds = $this->extractPortalMediaFileIds((string) ($sanitizedHtml ?? ''));

        $knownByFileId = [];
        foreach (array_merge($oldAttachments, $submittedAttachments) as $att) {
            if (is_array($att) && ! empty($att['file_id'])) {
                $fid = (string) $att['file_id'];
                $knownByFileId[$fid] = [
                    'file_id' => $fid,
                    'message_id' => ! empty($att['message_id']) ? (int) $att['message_id'] : ($knownByFileId[$fid]['message_id'] ?? null),
                    'file_size' => isset($att['file_size']) ? (int) $att['file_size'] : ($knownByFileId[$fid]['file_size'] ?? 0),
                    'chat_id' => ! empty($att['chat_id']) ? (string) $att['chat_id'] : ($knownByFileId[$fid]['chat_id'] ?? null),
                    'uploaded_at' => (string) ($att['uploaded_at'] ?? ($knownByFileId[$fid]['uploaded_at'] ?? now('Asia/Jakarta')->toDateTimeString())),
                ];
            }
        }

        foreach ($knownByFileId as $fid => $att) {
            if (! in_array($fid, $usedFileIds, true)) {
                $msgId = ! empty($att['message_id']) ? (int) $att['message_id'] : null;
                $chatId = ! empty($att['chat_id']) ? (string) $att['chat_id'] : null;
                if ($msgId) {
                    try {
                        $media->deleteTelegramMessage($chatId, $msgId);
                    } catch (Throwable $e) {
                        $this->safeLogWarning('Gagal menghapus gambar artikel yatim di Telegram: '.$e->getMessage());
                    }
                }
                Cache::forget('portal_art_tg_temp_media:'.$fid);
            }
        }

        $finalAttachments = [];
        $totalSize = 0;

        foreach ($usedFileIds as $fid) {
            $meta = $knownByFileId[$fid] ?? null;
            if (! $meta) {
                $cached = Cache::get('portal_art_tg_temp_media:'.$fid);
                if (is_array($cached)) {
                    $meta = [
                        'file_id' => $fid,
                        'message_id' => ! empty($cached['message_id']) ? (int) $cached['message_id'] : null,
                        'file_size' => (int) ($cached['file_size'] ?? 0),
                        'chat_id' => ! empty($cached['chat_id']) ? (string) $cached['chat_id'] : null,
                        'uploaded_at' => (string) ($cached['uploaded_at'] ?? now('Asia/Jakarta')->toDateTimeString()),
                    ];
                } else {
                    $meta = [
                        'file_id' => $fid,
                        'message_id' => null,
                        'file_size' => 0,
                        'chat_id' => null,
                        'uploaded_at' => now('Asia/Jakarta')->toDateTimeString(),
                    ];
                }
            }

            $finalAttachments[] = $meta;
            $totalSize += (int) ($meta['file_size'] ?? 0);
            Cache::forget('portal_art_tg_temp_media:'.$fid);
        }

        return [
            'attachments' => $finalAttachments,
            'total_size' => $totalSize,
        ];
    }

    /**
     * @return string[]
     */
    private function extractPortalMediaFileIds(string $html): array
    {
        if ($html === '') {
            return [];
        }

        preg_match_all('#/portal/media/([A-Za-z0-9_-]+)#i', $html, $matches);
        $ids = $matches[1] ?? [];

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    private function normalizePortalMediaUrls(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $sample = (string) (parse_url(route('portal.media', ['fileId' => '__FID__']), PHP_URL_PATH) ?: '/portal/media/__FID__');

        return (string) preg_replace_callback(
            '#(?:https?://[^"\'\s<>]+)?(?:/[^"\'\s<>]*)?/portal/media/([A-Za-z0-9_-]+)#i',
            fn (array $m) => str_replace('__FID__', $m[1], $sample),
            $html
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeAttachmentsJson(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    private function sanitizeRichHtml(string $html): ?string
    {
        $clean = trim($html);
        if ($clean === '') {
            return null;
        }

        $clean = (string) preg_replace('#<(script|iframe|object|embed|style)\b[^>]*>.*?</\1>#is', '', $clean);
        $clean = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        $clean = (string) preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $clean);

        return $clean;
    }

    private function safeLogWarning(string $message): void
    {
        try {
            Log::warning($message);
        } catch (Throwable) {
        }
    }
}
