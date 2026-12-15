<?php

namespace App\Http\Controllers;

use App\Models\NoteAccount;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class NoteAccountController extends Controller
{
    public function index(Request $request)
    {
        $type = trim((string) $request->query('type', ''));
        if (! in_array($type, ['', NoteAccount::TYPE_CATATAN, NoteAccount::TYPE_AKUN], true)) {
            $type = '';
        }

        $q = trim((string) $request->query('q', ''));
        $perPage = in_array((int) $request->query('per_page', 12), [12, 24, 50], true)
            ? (int) $request->query('per_page', 12)
            : 12;

        $query = NoteAccount::query()->with(['creator', 'updater']);

        if ($type !== '') {
            $query->where('type', $type);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('short_description', 'like', "%{$q}%")
                    ->orWhere('username', 'like', "%{$q}%")
                    ->orWhereHas('creator', fn ($cq) => $cq->where('name', 'like', "%{$q}%"));
            });
        }

        $items = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $stats = [
            'all' => NoteAccount::count(),
            'catatan' => NoteAccount::where('type', NoteAccount::TYPE_CATATAN)->count(),
            'akun' => NoteAccount::where('type', NoteAccount::TYPE_AKUN)->count(),
        ];

        return view('catatan-akun.index', compact('items', 'stats', 'type', 'q', 'perPage'));
    }

    public function create(Request $request)
    {
        $defaultType = trim((string) $request->query('type', NoteAccount::TYPE_CATATAN));
        if (! in_array($defaultType, [NoteAccount::TYPE_CATATAN, NoteAccount::TYPE_AKUN], true)) {
            $defaultType = NoteAccount::TYPE_CATATAN;
        }

        $noteAccount = new NoteAccount(['type' => $defaultType, 'attachments' => []]);

        return view('catatan-akun.form', [
            'mode' => 'create',
            'noteAccount' => $noteAccount,
            'defaultType' => old('type', $defaultType),
        ]);
    }

    public function edit(Request $request, NoteAccount $noteAccount)
    {
        if ($noteAccount->isNote() && $noteAccount->content) {
            $noteAccount->content = $this->normalizeTelegramMediaUrls((string) $noteAccount->content, $request);
        }

        return view('catatan-akun.form', [
            'mode' => 'edit',
            'noteAccount' => $noteAccount,
            'defaultType' => old('type', $noteAccount->type),
        ]);
    }

    public function print(Request $request, NoteAccount $noteAccount, DynamicConfigService $configService)
    {
        $noteAccount->loadMissing(['creator', 'updater']);
        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);

        $printedAt = format_tanggal_id($nowTz, true);
        $printedDateOnly = format_tanggal_id_lengkap($nowTz);
        $printedBy = $request->user()?->name ?? 'Sistem';
        $kabupatenKota = $kopData['identitas']['kabupaten_kota']
            ?? (trim((string) $configService->get('gerai_kabupaten_nama', '')) ?: 'Indonesia');
        $managerName = User::query()
            ->where('role_jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('name') ?: 'Manajer KDKMP';

        $createdAtWib = $noteAccount->created_at
            ? format_tanggal_id($noteAccount->created_at->copy()->setTimezone($tz), true)
            : '-';
        $updatedAtWib = $noteAccount->updated_at
            ? format_tanggal_id($noteAccount->updated_at->copy()->setTimezone($tz), true)
            : '-';

        $renderedContent = $noteAccount->isNote()
            ? $this->normalizeTelegramMediaUrls((string) ($noteAccount->content ?? ''), $request)
            : null;

        $initialShowPassword = $noteAccount->isAccount() && $request->boolean('show_password', false);

        return view('catatan-akun.print', array_merge($kopData, compact(
            'noteAccount',
            'renderedContent',
            'initialShowPassword',
            'createdAtWib',
            'updatedAtWib',
            'printedAt',
            'printedDateOnly',
            'printedBy',
            'kabupatenKota',
            'managerName'
        )));
    }

    public function detail(Request $request, NoteAccount $noteAccount)
    {
        $noteAccount->loadMissing(['creator', 'updater']);
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $content = $noteAccount->isNote()
            ? $this->normalizeTelegramMediaUrls((string) ($noteAccount->content ?? ''), $request)
            : '';

        return response()->json([
            'ok' => true,
            'item' => [
                'id' => $noteAccount->id,
                'type' => $noteAccount->type,
                'title' => $noteAccount->title,
                'short_description' => $noteAccount->short_description ?? '',
                'username' => $noteAccount->isAccount() ? ($noteAccount->username ?? '') : '',
                'password' => $noteAccount->isAccount() ? ($noteAccount->password ?? '') : '',
                'content' => $content,
                'attachments_count' => count((array) ($noteAccount->attachments ?? [])),
                'total_attachment_size' => (int) ($noteAccount->total_attachment_size ?? 0),
                'creator_name' => $noteAccount->creator?->name ?? 'Sistem',
                'updater_name' => $noteAccount->updater?->name ?? ($noteAccount->creator?->name ?? 'Sistem'),
                'created_at_wib' => $noteAccount->created_at ? format_tanggal_id($noteAccount->created_at->copy()->setTimezone($tz), true) : '-',
                'updated_at_wib' => $noteAccount->updated_at ? format_tanggal_id($noteAccount->updated_at->copy()->setTimezone($tz), true) : '-',
            ],
        ]);
    }

    public function revealPassword(NoteAccount $noteAccount)
    {
        abort_unless($noteAccount->isAccount(), 404, 'Entri ini bukan bertipe akun.');

        return response()->json([
            'ok' => true,
            'password' => (string) ($noteAccount->password ?? ''),
            'username' => (string) ($noteAccount->username ?? ''),
        ]);
    }

    /**
     * Custom Upload Adapter CKEditor 5: kompres gambar <= 1 MB (PHP GD) -> unggah ke Telegram Cloud -> kembalikan URL proxy.
     */
    public function uploadImage(Request $request, HybridMediaService $media)
    {
        abort_unless(
            kdkmp_can('catatan_akun', 'can_create') || kdkmp_can('catatan_akun', 'can_edit'),
            403,
            'Anda tidak memiliki hak mengunggah lampiran gambar.'
        );

        $request->validate([
            'upload' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:15360'],
        ], [
            'upload.required' => 'Berkas gambar wajib dipilih.',
            'upload.image' => 'Berkas harus berupa gambar (JPG, PNG, WEBP, GIF).',
            'upload.max' => 'Ukuran gambar mentah maksimal 15 MB sebelum kompresi.',
        ]);

        if (! $media->isTelegramConfigured()) {
            return response()->json([
                'error' => ['message' => 'Bot Token dan Chat ID Telegram wajib diatur di Master Pengaturan → Telegram.'],
            ], 422);
        }

        $file = $request->file('upload');
        $rawBinary = @file_get_contents($file->getRealPath());
        if ($rawBinary === false || $rawBinary === '') {
            return response()->json([
                'error' => ['message' => 'Gagal membaca berkas gambar yang diunggah.'],
            ], 422);
        }

        $compressedBinary = $media->compressImageToMaxBytes($rawBinary, 1048576, 1280);
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $userName = $request->user()?->name ?? 'Pengguna';
        $caption = "LAMPIRAN CATATAN KDKMP • Oleh: {$userName} • Waktu: ".$nowTz->format('d/m/Y H:i').' WIB';
        $filename = 'catatan_'.$nowTz->format('Ymd_His').'_'.substr(md5(uniqid('', true)), 0, 6).'.jpg';

        try {
            $tg = $media->uploadBinaryPhotoToTelegram($compressedBinary, $filename, $caption);
        } catch (Throwable $e) {
            return response()->json([
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        $uploadedAt = $nowTz->toDateTimeString();
        $meta = [
            'file_id' => $tg['file_id'],
            'message_id' => $tg['message_id'],
            'file_size' => (int) ($tg['file_size'] ?? strlen($compressedBinary)),
            'chat_id' => $tg['chat_id'],
            'uploaded_at' => $uploadedAt,
        ];

        Cache::put('note_tg_temp_media:'.$tg['file_id'], $meta, now()->addHours(12));

        $proxyUrl = (string) (parse_url(route('media.telegram', ['fileId' => $tg['file_id']]), PHP_URL_PATH) ?: '/media/telegram/'.$tg['file_id']);

        return response()->json([
            'url' => $proxyUrl,
            'file_id' => $meta['file_id'],
            'message_id' => $meta['message_id'],
            'file_size' => $meta['file_size'],
            'chat_id' => $meta['chat_id'],
            'uploaded_at' => $uploadedAt,
        ]);
    }

    /**
     * Real-time delete gambar saat dihapus dari CKEditor 5 atau saat form tambah/edit dibatalkan.
     */
    public function deleteImage(Request $request, HybridMediaService $media)
    {
        abort_unless(
            kdkmp_can('catatan_akun', 'can_create') || kdkmp_can('catatan_akun', 'can_edit'),
            403,
            'Anda tidak memiliki hak menghapus lampiran gambar.'
        );

        $rawContent = trim((string) $request->getContent());
        $jsonPayload = $rawContent !== '' ? json_decode($rawContent, true) : null;
        $input = is_array($jsonPayload) ? array_merge($request->all(), $jsonPayload) : $request->all();

        $noteId = ! empty($input['note_id']) ? (int) $input['note_id'] : null;
        $noteAccount = $noteId ? NoteAccount::find($noteId) : null;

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
                $fromNote = collect((array) ($noteAccount?->attachments ?? []))->firstWhere('file_id', $fileId);
                $fromCache = Cache::get('note_tg_temp_media:'.$fileId);
                $resolved = is_array($fromNote) ? $fromNote : (is_array($fromCache) ? $fromCache : null);

                if (! $resolved) {
                    $other = NoteAccount::query()->where('attachments', 'like', '%'.$fileId.'%')->first(['id', 'attachments']);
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
                    $this->safeLogWarning('Gagal menghapus pesan lampiran catatan dari Telegram Cloud: '.$e->getMessage(), [
                        'file_id' => $fileId,
                        'message_id' => $messageId,
                    ]);
                }
            }

            if ($fileId !== '') {
                Cache::forget('note_tg_temp_media:'.$fileId);
                $deletedFileIds[] = $fileId;
            }
            $deletedCount++;
        }

        if ($noteAccount && ! empty($deletedFileIds)) {
            $remaining = array_values(array_filter(
                (array) ($noteAccount->attachments ?? []),
                fn ($att) => is_array($att) && ! in_array((string) ($att['file_id'] ?? ''), $deletedFileIds, true)
            ));
            $noteAccount->attachments = $remaining;
            $noteAccount->total_attachment_size = array_sum(array_map(
                fn ($att) => (int) ($att['file_size'] ?? 0),
                $remaining
            ));
            $noteAccount->save();
        }

        return response()->json([
            'ok' => true,
            'deleted_count' => $deletedCount,
            'deleted_file_ids' => $deletedFileIds,
        ]);
    }

    /**
     * Proxy streaming gambar lampiran catatan langsung dari Telegram Cloud (tanpa simpan di hosting).
     */
    public function media(string $fileId, HybridMediaService $media)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $fileId) === 1, 404);

        $authorized = Cache::has('note_tg_temp_media:'.$fileId)
            || NoteAccount::query()
                ->where(function ($q) use ($fileId) {
                    $q->where('attachments', 'like', '%'.$fileId.'%')
                        ->orWhere('content', 'like', '%/media/telegram/'.$fileId.'%');
                })
                ->exists();

        abort_unless($authorized, 404, 'Lampiran gambar catatan tidak ditemukan.');

        try {
            $stream = $media->streamFileFromTelegram($fileId);
            $ext = strtolower(pathinfo($stream['file_path'], PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/jpeg',
            };

            return response($stream['body'], 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="catatan_'.basename($stream['file_path']).'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        } catch (Throwable $e) {
            abort(404, 'Gambar catatan gagal dimuat dari Telegram Cloud: '.$e->getMessage());
        }
    }

    public function store(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'type' => ['required', 'in:catatan,akun'],
            'title' => ['required', 'string', 'max:200'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'username' => ['required_if:type,akun', 'nullable', 'string', 'max:200'],
            'password' => ['required_if:type,akun', 'nullable', 'string', 'max:500'],
            'content' => ['nullable', 'string', 'max:500000'],
            'attachments_json' => ['nullable', 'string', 'max:500000'],
        ], [
            'title.required' => 'Judul catatan atau nama layanan akun wajib diisi.',
            'username.required_if' => 'Username / ID login wajib diisi untuk tipe Akun.',
            'password.required_if' => 'Password wajib diisi untuk tipe Akun.',
        ]);

        $type = $data['type'];
        $isAkun = $type === NoteAccount::TYPE_AKUN;
        $userId = $request->user()?->id;
        $sanitizedContent = ! $isAkun ? $this->sanitizeRichHtml((string) ($data['content'] ?? '')) : null;
        $submittedAttachments = $this->decodeAttachmentsJson($request->input('attachments_json'));

        $synced = $this->reconcileAttachmentsAndCleanup(
            $sanitizedContent,
            [],
            $submittedAttachments,
            $isAkun,
            $media
        );

        $item = NoteAccount::create([
            'type' => $type,
            'title' => trim($data['title']),
            'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
            'username' => $isAkun ? trim((string) ($data['username'] ?? '')) : null,
            'password' => $isAkun ? (string) ($data['password'] ?? '') : null,
            'content' => $sanitizedContent,
            'attachments' => $synced['attachments'],
            'total_attachment_size' => $synced['total_size'],
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $label = $isAkun ? 'Akun Portal' : 'Catatan';
        ActivityLogger::log(
            'TAMBAH_CATATAN_AKUN',
            'Catatan & Akun',
            "Menambahkan {$label} \"{$item->title}\"",
            $request->user(),
            $request
        );

        return redirect()
            ->route('catatan-akun.index')
            ->with('success', "{$label} \"{$item->title}\" berhasil disimpan.");
    }

    public function update(Request $request, NoteAccount $noteAccount, HybridMediaService $media)
    {
        $data = $request->validate([
            'type' => ['required', 'in:catatan,akun'],
            'title' => ['required', 'string', 'max:200'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'username' => ['required_if:type,akun', 'nullable', 'string', 'max:200'],
            'password' => ['nullable', 'string', 'max:500'],
            'content' => ['nullable', 'string', 'max:500000'],
            'attachments_json' => ['nullable', 'string', 'max:500000'],
        ], [
            'title.required' => 'Judul catatan atau nama layanan akun wajib diisi.',
            'username.required_if' => 'Username / ID login wajib diisi untuk tipe Akun.',
        ]);

        $type = $data['type'];
        $isAkun = $type === NoteAccount::TYPE_AKUN;
        $newPassword = (string) ($data['password'] ?? '');

        if ($isAkun && $newPassword === '' && ! $noteAccount->password) {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['password' => 'Password wajib diisi untuk tipe Akun.']);
        }

        $sanitizedContent = ! $isAkun ? $this->sanitizeRichHtml((string) ($data['content'] ?? '')) : null;
        $oldAttachments = is_array($noteAccount->attachments) ? $noteAccount->attachments : [];
        $submittedAttachments = $this->decodeAttachmentsJson($request->input('attachments_json'));

        $synced = $this->reconcileAttachmentsAndCleanup(
            $sanitizedContent,
            $oldAttachments,
            $submittedAttachments,
            $isAkun,
            $media
        );

        $payload = [
            'type' => $type,
            'title' => trim($data['title']),
            'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
            'username' => $isAkun ? trim((string) ($data['username'] ?? '')) : null,
            'content' => $sanitizedContent,
            'attachments' => $synced['attachments'],
            'total_attachment_size' => $synced['total_size'],
            'updated_by' => $request->user()?->id,
        ];

        if ($isAkun) {
            if ($newPassword !== '') {
                $payload['password'] = $newPassword;
            }
        } else {
            $payload['password'] = null;
        }

        $noteAccount->update($payload);

        $label = $isAkun ? 'Akun Portal' : 'Catatan';
        ActivityLogger::log(
            'EDIT_CATATAN_AKUN',
            'Catatan & Akun',
            "Memperbarui {$label} \"{$noteAccount->title}\"",
            $request->user(),
            $request
        );

        return redirect()
            ->route('catatan-akun.index')
            ->with('success', "{$label} \"{$noteAccount->title}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, NoteAccount $noteAccount, HybridMediaService $media)
    {
        $title = $noteAccount->title;
        $label = $noteAccount->isAccount() ? 'Akun Portal' : 'Catatan';

        // Kumpulkan seluruh lampiran gambar (dari kolom attachments + pemindaian cadangan regex content)
        $byFileId = [];
        foreach ((array) ($noteAccount->attachments ?? []) as $att) {
            if (is_array($att) && ! empty($att['file_id'])) {
                $byFileId[(string) $att['file_id']] = $att;
            }
        }

        foreach ($this->extractTelegramFileIds((string) ($noteAccount->content ?? '')) as $fid) {
            if (! isset($byFileId[$fid])) {
                $cached = Cache::get('note_tg_temp_media:'.$fid);
                $byFileId[$fid] = is_array($cached) ? $cached : ['file_id' => $fid];
            }
        }

        foreach ($byFileId as $fid => $att) {
            $messageId = ! empty($att['message_id']) ? (int) $att['message_id'] : null;
            $chatId = ! empty($att['chat_id']) ? (string) $att['chat_id'] : null;
            if ($messageId) {
                try {
                    $media->deleteTelegramMessage($chatId, $messageId);
                } catch (Throwable $e) {
                    $this->safeLogWarning('Gagal menghapus foto catatan di Telegram saat menghapus catatan: '.$e->getMessage(), [
                        'note_id' => $noteAccount->id,
                        'file_id' => $fid,
                        'message_id' => $messageId,
                    ]);
                }
            }
            Cache::forget('note_tg_temp_media:'.$fid);
        }

        $noteAccount->delete();

        ActivityLogger::log(
            'HAPUS_CATATAN_AKUN',
            'Catatan & Akun',
            "Menghapus {$label} \"{$title}\"",
            $request->user(),
            $request
        );

        return redirect()
            ->route('catatan-akun.index')
            ->with('success', "{$label} \"{$title}\" beserta lampiran fotonya berhasil dihapus.");
    }

    /**
     * Pengaman ganda server: sinkronkan daftar metadata attachments berdasarkan HTML final
     * serta hapus pesan gambar yang sudah dibuang dari konten di Telegram Cloud.
     *
     * @param  array<int, array<string, mixed>>  $oldAttachments
     * @param  array<int, array<string, mixed>>  $submittedAttachments
     * @return array{attachments: array<int, array<string, mixed>>, total_size: int}
     */
    private function reconcileAttachmentsAndCleanup(
        ?string $sanitizedHtml,
        array $oldAttachments,
        array $submittedAttachments,
        bool $isAkun,
        HybridMediaService $media
    ): array {
        $usedFileIds = $isAkun ? [] : $this->extractTelegramFileIds((string) ($sanitizedHtml ?? ''));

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

        // Hapus di Telegram semua file lama/baru yang tidak lagi muncul di konten final
        foreach ($knownByFileId as $fid => $att) {
            if (! in_array($fid, $usedFileIds, true)) {
                $msgId = ! empty($att['message_id']) ? (int) $att['message_id'] : null;
                $chatId = ! empty($att['chat_id']) ? (string) $att['chat_id'] : null;
                if ($msgId) {
                    try {
                        $media->deleteTelegramMessage($chatId, $msgId);
                    } catch (Throwable $e) {
                        $this->safeLogWarning('Gagal menghapus gambar yatim catatan di Telegram Cloud: '.$e->getMessage(), [
                            'file_id' => $fid,
                            'message_id' => $msgId,
                        ]);
                    }
                }
                Cache::forget('note_tg_temp_media:'.$fid);
            }
        }

        $finalAttachments = [];
        $totalSize = 0;

        foreach ($usedFileIds as $fid) {
            $meta = $knownByFileId[$fid] ?? null;
            if (! $meta) {
                $cached = Cache::get('note_tg_temp_media:'.$fid);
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
            Cache::forget('note_tg_temp_media:'.$fid);
        }

        return [
            'attachments' => $finalAttachments,
            'total_size' => $totalSize,
        ];
    }

    /**
     * Ekstrak seluruh file_id gambar dari URL /media/telegram/{file_id} dalam HTML catatan.
     *
     * @return string[]
     */
    private function extractTelegramFileIds(string $html): array
    {
        if ($html === '') {
            return [];
        }

        preg_match_all('#/media/telegram/([A-Za-z0-9_-]+)#i', $html, $matches);
        $ids = $matches[1] ?? [];

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    /**
     * Normalisasi URL /media/telegram/{file_id} agar selalu sesuai base path domain aktif (root cPanel maupun XAMPP subfolder).
     */
    private function normalizeTelegramMediaUrls(string $html, Request $request): string
    {
        if ($html === '') {
            return '';
        }

        $sample = (string) (parse_url(route('media.telegram', ['fileId' => '__FID__']), PHP_URL_PATH) ?: '/media/telegram/__FID__');

        return (string) preg_replace_callback(
            '#(?:https?://[^"\'\s<>]+)?(?:/[^"\'\s<>]*)?/media/telegram/([A-Za-z0-9_-]+)#i',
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

    /**
     * Bersihkan tag/atribut berbahaya dari konten HTML editor sambil mempertahankan struktur tabel,
     * gambar lampiran, format teks, serta pembatas rumus LaTeX ($...$ / $$...$$).
     */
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

    /**
     * Catat warning ringan ke log aplikasi tanpa pernah menggagalkan alur pengguna jika file log tidak bisa ditulis.
     *
     * @param  array<string, mixed>  $context
     */
    private function safeLogWarning(string $message, array $context = []): void
    {
        try {
            Log::warning($message, $context);
        } catch (Throwable) {
        }
    }
}
