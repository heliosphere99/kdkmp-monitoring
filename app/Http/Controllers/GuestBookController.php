<?php

namespace App\Http\Controllers;

use App\Models\GuestBook;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\OperationalCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class GuestBookController extends Controller
{
    public function home(Request $request, DynamicConfigService $configService, OperationalCalendarService $calendarService)
    {
        if (kdkmp_setting('enable_public_portal', '0') === '1') {
            return app(PublicPortalController::class)->home($request, $configService, $calendarService);
        }

        $data = $this->loadGuestBookData($request, $configService);
        $data['upcomingAgendas'] = $calendarService->getUpcomingHomeAgendas(5);

        return view('welcome', $data);
    }

    public function publicPage(Request $request, DynamicConfigService $configService)
    {
        $data = $this->loadGuestBookData($request, $configService);

        return view('portal.public.guestbook', $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadGuestBookData(Request $request, DynamicConfigService $configService): array
    {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $todayStr = now($tz)->toDateString();
        $nowCarbon = now($tz);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'visit_date' => trim((string) $request->query('visit_date', '')),
        ];

        if (! Schema::hasTable('guest_books')) {
            $guestBooks = new LengthAwarePaginator([], 0, 10);
            $stats = [
                'today_count' => 0,
                'month_count' => 0,
                'total_photos' => 0,
            ];

            return compact('guestBooks', 'stats', 'filters', 'tz');
        }

        $query = GuestBook::query()->with('creator');

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('guest_name', 'like', "%{$q}%")
                    ->orWhere('institution', 'like', "%{$q}%")
                    ->orWhere('purpose', 'like', "%{$q}%")
                    ->orWhere('host_received_by', 'like', "%{$q}%");
            });
        }

        if ($filters['visit_date'] !== '') {
            $query->whereDate('visit_date', $filters['visit_date']);
        }

        $guestBooks = $query
            ->orderByDesc('visit_date')
            ->orderByDesc('visit_time')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $totalPhotos = 0;
        GuestBook::query()->whereNotNull('photos')->select(['id', 'photos'])->chunkById(200, function ($rows) use (&$totalPhotos) {
            foreach ($rows as $r) {
                $totalPhotos += count((array) ($r->photos ?? []));
            }
        });

        $stats = [
            'today_count' => GuestBook::whereDate('visit_date', $todayStr)->count(),
            'month_count' => GuestBook::whereYear('visit_date', $nowCarbon->year)->whereMonth('visit_date', $nowCarbon->month)->count(),
            'total_photos' => $totalPhotos,
        ];

        return compact('guestBooks', 'stats', 'filters', 'tz');
    }

    public function store(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        // Honeypot proteksi anti-spam bot
        if (trim((string) $request->input('website_hp', '')) !== '') {
            abort(422, 'Permintaan ditolak oleh proteksi anti-spam.');
        }

        $validated = $request->validate([
            'visit_date' => ['nullable', 'date'],
            'visit_time' => ['nullable', 'string', 'max:10'],
            'guest_name' => ['required', 'string', 'max:160'],
            'institution' => ['nullable', 'string', 'max:200'],
            'position' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'purpose' => ['required', 'string', 'max:2000'],
            'host_received_by' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'canvas_photos' => ['nullable', 'array', 'max:5'],
            'canvas_photos.*' => ['nullable', 'string'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['nullable', 'image', 'max:10240'],
        ], [
            'guest_name.required' => 'Nama lengkap tamu wajib diisi.',
            'purpose.required' => 'Maksud dan tujuan kunjungan wajib diisi.',
            'canvas_photos.max' => 'Maksimal 5 foto dokumentasi yang dapat diunggah.',
            'photos.max' => 'Maksimal 5 foto dokumentasi yang dapat diunggah.',
        ]);

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);

        $visitDate = ! empty($validated['visit_date'])
            ? Carbon::parse($validated['visit_date'], $tz)->toDateString()
            : $nowTz->toDateString();

        $rawTime = trim((string) ($validated['visit_time'] ?? ''));
        $visitTime = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $rawTime)
            ? (strlen($rawTime) === 5 ? $rawTime.':00' : $rawTime)
            : $nowTz->format('H:i:s');

        // Kumpulkan maksimal 5 biner foto (dari canvas_photos ataupun multipart photos[])
        $rawBinaries = [];
        foreach ((array) $request->input('canvas_photos', []) as $dataUrl) {
            if (count($rawBinaries) >= 5 || ! is_string($dataUrl) || trim($dataUrl) === '') {
                continue;
            }
            try {
                [$bin] = $media->decodeImageDataUrl($dataUrl);
                $rawBinaries[] = $bin;
            } catch (Throwable) {
            }
        }

        if ($request->hasFile('photos')) {
            foreach ((array) $request->file('photos') as $uploadedFile) {
                if (count($rawBinaries) >= 5 || ! $uploadedFile || ! $uploadedFile->isValid()) {
                    continue;
                }
                $content = @file_get_contents($uploadedFile->getRealPath());
                if (is_string($content) && $content !== '') {
                    $rawBinaries[] = $content;
                }
            }
        }

        $savedPhotos = [];
        $totalPhotoSize = 0;
        $captionBase = implode(' • ', array_filter([
            'BUKU TAMU',
            Carbon::parse($visitDate, $tz)->format('d/m/Y').' '.substr($visitTime, 0, 5).' WIB',
            trim($validated['guest_name']),
            trim((string) ($validated['institution'] ?? '')) ?: null,
            Str::limit(trim($validated['purpose']), 160),
        ]));

        $telegramReady = $media->isTelegramConfigured();

        foreach ($rawBinaries as $idx => $bin) {
            // Kompres server-side PHP GD agar dipastikan <= 1 MB (1.048.576 bytes)
            $compressed = $media->compressImageToMaxBytes($bin, 1048576, 1600);
            $fileName = 'buku-tamu-'.($idx + 1).'-'.Str::random(6).'.jpg';

            if ($telegramReady) {
                try {
                    $uploaded = $media->uploadBinaryPhotoToTelegram(
                        $compressed,
                        $fileName,
                        $captionBase.' (Foto #'.($idx + 1).')'
                    );
                    $savedPhotos[] = [
                        'file_id' => $uploaded['file_id'],
                        'message_id' => $uploaded['message_id'],
                        'file_size' => (int) $uploaded['file_size'],
                        'uploaded_at' => $nowTz->toIso8601String(),
                    ];
                    $totalPhotoSize += (int) $uploaded['file_size'];
                    continue;
                } catch (Throwable) {
                }
            }

            // Fallback lokal apabila Telegram belum diatur (tetap terkompres <= 1 MB)
            $localItem = $media->storeBinaryImage($compressed, 'jpg', 'buku-tamu', $captionBase, $fileName, false);
            $savedPhotos[] = [
                'file_id' => null,
                'local_path' => $localItem['local_path'],
                'message_id' => null,
                'file_size' => (int) $localItem['file_size'],
                'uploaded_at' => $nowTz->toIso8601String(),
            ];
            $totalPhotoSize += (int) $localItem['file_size'];
        }

        $guestBook = GuestBook::create([
            'visit_date' => $visitDate,
            'visit_time' => $visitTime,
            'guest_name' => trim($validated['guest_name']),
            'institution' => trim((string) ($validated['institution'] ?? '')) ?: null,
            'position' => trim((string) ($validated['position'] ?? '')) ?: null,
            'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
            'purpose' => trim($validated['purpose']),
            'host_received_by' => trim((string) ($validated['host_received_by'] ?? '')) ?: null,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'photos' => ! empty($savedPhotos) ? $savedPhotos : null,
            'total_photo_size' => $totalPhotoSize,
            'created_by' => $request->user()?->id,
            'ip_address' => app(\App\Services\NetworkAuditService::class)->resolveClientIp($request),
        ]);

        $instLabel = $guestBook->institution ? " ({$guestBook->institution})" : '';
        \App\Services\ActivityLogger::log(
            'BUKU_TAMU',
            'Buku Tamu',
            "Kunjungan buku tamu: {$guestBook->guest_name}{$instLabel}",
            $request->user(),
            $request
        );

        $redirectRoute = kdkmp_setting('enable_public_portal', '0') === '1' ? 'buku-tamu.index' : 'home';

        return redirect()
            ->route($redirectRoute)
            ->with('success', 'Terima kasih, kunjungan Anda berhasil dicatat ke Buku Tamu.');
    }

    public function photo(string $fileId, HybridMediaService $media)
    {
        $candidates = GuestBook::query()
            ->where('photos', 'like', '%'.$fileId.'%')
            ->get(['id', 'photos']);

        $matched = $candidates->first(function (GuestBook $gb) use ($fileId) {
            foreach ((array) ($gb->photos ?? []) as $p) {
                if (is_array($p) && (($p['file_id'] ?? $p['telegram_file_id'] ?? null) === $fileId)) {
                    return true;
                }
            }

            return false;
        });

        abort_if(! $matched, 404, 'Foto buku tamu tidak ditemukan.');

        try {
            $stream = $media->streamFileFromTelegram($fileId);
        } catch (Throwable $e) {
            abort(502, $e->getMessage());
        }

        $ext = strtolower(pathinfo((string) ($stream['file_path'] ?? ''), PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };

        return response($stream['body'], 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) $stream['size'],
            'Content-Disposition' => 'inline; filename="buku-tamu-'.$matched->id.'.'.($ext ?: 'jpg').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function update(Request $request, GuestBook $guestBook, DynamicConfigService $configService)
    {
        $validated = $request->validate([
            'visit_date' => ['required', 'date'],
            'visit_time' => ['required', 'string', 'max:10'],
            'guest_name' => ['required', 'string', 'max:160'],
            'institution' => ['nullable', 'string', 'max:200'],
            'position' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'purpose' => ['required', 'string', 'max:2000'],
            'host_received_by' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $rawTime = trim((string) $validated['visit_time']);

        $guestBook->update([
            'visit_date' => Carbon::parse($validated['visit_date'], $tz)->toDateString(),
            'visit_time' => strlen($rawTime) === 5 ? $rawTime.':00' : $rawTime,
            'guest_name' => trim($validated['guest_name']),
            'institution' => trim((string) ($validated['institution'] ?? '')) ?: null,
            'position' => trim((string) ($validated['position'] ?? '')) ?: null,
            'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
            'purpose' => trim($validated['purpose']),
            'host_received_by' => trim((string) ($validated['host_received_by'] ?? '')) ?: null,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ]);

        $redirectRoute = kdkmp_setting('enable_public_portal', '0') === '1' ? 'buku-tamu.index' : 'home';

        return redirect()
            ->route($redirectRoute)
            ->with('success', "Data kunjungan {$guestBook->guest_name} berhasil diperbarui.");
    }

    public function destroy(GuestBook $guestBook, HybridMediaService $media)
    {
        foreach ((array) ($guestBook->photos ?? []) as $photo) {
            if (! is_array($photo)) {
                continue;
            }
            if (! empty($photo['message_id'])) {
                $media->deleteTelegramMessage(null, (int) $photo['message_id']);
            }
            if (! empty($photo['local_path'])) {
                $abs = public_path(ltrim((string) $photo['local_path'], '/'));
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }

        $name = $guestBook->guest_name;
        $guestBook->delete();

        \App\Services\ActivityLogger::log('BUKU_TAMU', 'Buku Tamu', "Menghapus entri buku tamu atas nama {$name}");

        $redirectRoute = kdkmp_setting('enable_public_portal', '0') === '1' ? 'buku-tamu.index' : 'home';

        return redirect()
            ->route($redirectRoute)
            ->with('success', "Data buku tamu atas nama {$name} (beserta dokumentasi foto terkait) berhasil dihapus.");
    }

    public function printA4(Request $request, DynamicConfigService $configService)
    {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $q = trim((string) $request->query('q', ''));
        $visitDate = trim((string) $request->query('visit_date', ''));

        $query = GuestBook::query();
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('guest_name', 'like', "%{$q}%")
                    ->orWhere('institution', 'like', "%{$q}%")
                    ->orWhere('purpose', 'like', "%{$q}%");
            });
        }
        if ($visitDate !== '') {
            $query->whereDate('visit_date', $visitDate);
        }

        $guestBooks = $query
            ->orderByDesc('visit_date')
            ->orderByDesc('visit_time')
            ->orderByDesc('id')
            ->get();

        $printedAt = now($tz)->format('d/m/Y H:i').' WIB';

        return view('guestbook.print', array_merge($configService->kopSuratWebData(), compact(
            'guestBooks',
            'q',
            'visitDate',
            'printedAt',
            'tz'
        )));
    }
}
