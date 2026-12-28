<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class HybridMediaService
{
    public function __construct(private DynamicConfigService $configService) {}

    /**
     * Proses array payload dari komponen <x-photo-uploader>
     * (mendukung file baru base64 terkompresi/terotasi dan file lama yang dipertahankan/dirotasi).
     */
    public function processUploaderItems(
        array $existingJsonItems,
        array $submittedItems,
        string $modul,
        string $captionPrefix = '',
        int $maxFiles = 5,
        bool $sendTelegram = true,
        ?int $maxBytes = null
    ): array {
        $result = [];

        foreach (array_slice($submittedItems, 0, $maxFiles) as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $dataUrl = $item['data_url'] ?? null;
            $rawExistingPath = $item['local_path'] ?? null;
            $existingPath = is_string($rawExistingPath) && $rawExistingPath !== ''
                ? ltrim(str_replace('\\', '/', trim($rawExistingPath)), '/')
                : null;
            $existingTgId = $item['telegram_file_id'] ?? null;

            if ($dataUrl && str_starts_with($dataUrl, 'data:image/')) {
                $saved = $this->storeBase64Image(
                    $dataUrl,
                    $modul,
                    trim($captionPrefix.' (Foto #'.($idx + 1).')'),
                    $item['name'] ?? null,
                    $sendTelegram,
                    $maxBytes
                );
                if ($saved) {
                    $result[] = $saved;
                }
            } elseif ($existingPath && file_exists(public_path($existingPath))) {
                $matchedExisting = collect($existingJsonItems)->first(function ($old) use ($existingPath, $existingTgId) {
                    return is_array($old) && (
                        ($existingPath && ($old['local_path'] ?? null) === $existingPath)
                        || ($existingTgId && ($old['telegram_file_id'] ?? null) === $existingTgId)
                    );
                });
                $existingSize = (int) (($matchedExisting['file_size'] ?? 0) ?: (@filesize(public_path($existingPath)) ?: 0));

                $result[] = [
                    'local_path' => $existingPath,
                    'telegram_file_id' => $sendTelegram ? $existingTgId : null,
                    'original_name' => $item['name'] ?? basename($existingPath),
                    'file_size' => $existingSize,
                ];
            }
        }

        return $result;
    }

    public function storeBase64Image(
        string $dataUrl,
        string $modul,
        string $caption = '',
        ?string $originalName = null,
        bool $sendTelegram = true,
        ?int $maxBytes = null
    ): ?array {
        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', $dataUrl, $matches)) {
            return null;
        }

        $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
        $binary = base64_decode($matches[2], true);
        if ($binary === false) {
            return null;
        }

        if ($maxBytes !== null && strlen($binary) > $maxBytes) {
            $maxKb = (int) round($maxBytes / 1024);
            throw ValidationException::withMessages([
                'photos' => "Ukuran foto melebihi batas maksimal {$maxKb} KB.",
            ]);
        }

        return $this->storeBinaryImage($binary, $ext, $modul, $caption, $originalName, $sendTelegram);
    }

    public function storeBinaryImage(
        string $binary,
        string $ext,
        string $modul,
        string $caption = '',
        ?string $originalName = null,
        bool $sendTelegram = true
    ): array {
        $relativeDir = 'uploads/'.trim($modul, '/').'/'.now()->format('Y').'/'.now()->format('m');
        $absDir = public_path($relativeDir);
        if (! is_dir($absDir)) {
            @mkdir($absDir, 0777, true);
            @chmod($absDir, 0777);
        }

        $filename = Str::uuid()->toString().'.'.$ext;
        $relativePath = $relativeDir.'/'.$filename;
        $absPath = public_path($relativePath);

        file_put_contents($absPath, $binary);
        $localSize = strlen($binary);

        $tgMeta = $sendTelegram ? $this->backupToTelegramDetailed($absPath, $caption, false) : null;
        $fileSize = (int) (($tgMeta['file_size'] ?? 0) ?: $localSize);

        return [
            'local_path' => $relativePath,
            'telegram_file_id' => $tgMeta['file_id'] ?? null,
            'original_name' => $originalName ?: $filename,
            'file_size' => $fileSize,
        ];
    }

    public function storeUploadedFile(UploadedFile $file, string $modul, string $caption = '', bool $sendTelegram = true): array
    {
        $relativeDir = 'uploads/'.trim($modul, '/').'/'.now()->format('Y').'/'.now()->format('m');
        $absDir = public_path($relativeDir);
        if (! is_dir($absDir)) {
            @mkdir($absDir, 0777, true);
            @chmod($absDir, 0777);
        }

        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$ext;
        $relativePath = $relativeDir.'/'.$filename;
        $file->move($absDir, $filename);

        $absPath = public_path($relativePath);
        $localSize = (int) (@filesize($absPath) ?: 0);
        $isDocument = $ext === 'pdf';
        $tgMeta = $sendTelegram ? $this->backupToTelegramDetailed($absPath, $caption, $isDocument) : null;
        $fileSize = (int) (($tgMeta['file_size'] ?? 0) ?: $localSize);

        return [
            'local_path' => $relativePath,
            'telegram_file_id' => $tgMeta['file_id'] ?? null,
            'original_name' => $originalName,
            'file_size' => $fileSize,
        ];
    }

    public function backupToTelegram(string $absFilePath, string $caption = '', bool $asDocument = false): ?string
    {
        $res = $this->backupToTelegramDetailed($absFilePath, $caption, $asDocument);

        return $res['file_id'];
    }

    /**
     * Kirim file ke Telegram Bot API sekaligus mengembalikan file_id, file_size riil (bytes), message_id, chat_id, dan detail error.
     *
     * @return array{ok: bool, file_id: ?string, file_size: int, message_id: ?int, chat_id: string, error: ?string}
     */
    public function backupToTelegramDetailed(string $absFilePath, string $caption = '', bool $asDocument = false): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'Bot Token atau Chat ID Telegram belum diisi.'];
        }

        if (! is_file($absFilePath) || ! is_readable($absFilePath)) {
            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'File sementara tidak dapat dibaca: '.$absFilePath];
        }

        clearstatcache(true, $absFilePath);
        $localFallbackSize = (int) (@filesize($absFilePath) ?: 0);
        if ($localFallbackSize <= 0) {
            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'File kosong (0 bytes) tidak dapat dikirim ke Telegram.'];
        }

        $payload = @file_get_contents($absFilePath);
        if ($payload === false || $payload === '') {
            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'Gagal membaca konten file untuk diunggah ke Telegram.'];
        }

        try {
            $endpoint = $asDocument ? 'sendDocument' : 'sendPhoto';
            $field = $asDocument ? 'document' : 'photo';

            $response = Http::connectTimeout(15)
                ->timeout(60)
                ->withOptions($this->telegramCurlOptions())
                ->attach($field, $this->prepareAttachPayload($payload), basename($absFilePath))
                ->post("https://api.telegram.org/bot{$token}/{$endpoint}", [
                    'chat_id' => $chatId,
                    'caption' => Str::limit($caption ?: 'Backup KDKMP Desa Lawatan', 950),
                ]);

            if (! $response->successful() || ($response->json('ok') === false)) {
                $desc = $response->json('description') ?: ('HTTP '.$response->status());

                $desc = SecuritySanitizer::maskSensitive((string) ($response->json('description') ?? ('HTTP '.$response->status())), [$token]);
                return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'Telegram API: '.$desc];
            }

            $json = $response->json();
            $messageId = isset($json['result']['message_id']) ? (int) $json['result']['message_id'] : null;

            if ($asDocument) {
                $fileId = $json['result']['document']['file_id'] ?? null;
                $tgSize = (int) ($json['result']['document']['file_size'] ?? 0);

                return [
                    'ok' => ! empty($fileId),
                    'file_id' => $fileId,
                    'file_size' => $tgSize > 0 ? $tgSize : $localFallbackSize,
                    'message_id' => $messageId,
                    'chat_id' => $chatId,
                    'error' => empty($fileId) ? 'Telegram tidak mengembalikan document.file_id.' : null,
                ];
            }

            $photos = $json['result']['photo'] ?? [];
            if (! empty($photos)) {
                $largest = end($photos);
                $fileId = $largest['file_id'] ?? null;
                $tgSize = (int) ($largest['file_size'] ?? 0);

                return [
                    'ok' => ! empty($fileId),
                    'file_id' => $fileId,
                    'file_size' => $tgSize > 0 ? $tgSize : $localFallbackSize,
                    'message_id' => $messageId,
                    'chat_id' => $chatId,
                    'error' => empty($fileId) ? 'Telegram tidak mengembalikan photo.file_id.' : null,
                ];
            }

            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => $messageId, 'chat_id' => $chatId, 'error' => 'Respons Telegram tidak memuat objek file.'];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'file_id' => null,
                'file_size' => 0,
                'message_id' => null,
                'chat_id' => $chatId,
                'error' => 'Koneksi Telegram error: '.SecuritySanitizer::friendlyError($e, 'Koneksi ke server Telegram terputus atau timeout.', [$token]),
            ];
        }
    }

    public function testTelegramConnection(?string $token = null, ?string $chatId = null): array
    {
        $savedToken = trim((string) $this->configService->get('telegram_bot_token', ''));
        $tokenInput = trim((string) ($token ?? ''));
        $token = SecuritySanitizer::isMaskedPlaceholder($tokenInput) ? $savedToken : $tokenInput;
        $chatId = trim((string) ($chatId ?? $this->configService->get('telegram_chat_id', '')));

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'message' => 'Bot Token dan Chat ID wajib diisi.'];
        }

        try {
            $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => "✅ Tes koneksi berhasil dari *KDKMP Monitoring Desa Lawatan* (".now()->format('d/m/Y H:i:s').').',
                'parse_mode' => 'Markdown',
            ]);

            if ($resp->successful() && ($resp->json('ok') === true)) {
                return ['ok' => true, 'message' => 'Pesan uji coba berhasil terkirim ke Telegram!'];
            }

            $desc = SecuritySanitizer::maskSensitive((string) ($resp->json('description') ?? $resp->status()), [$token]);

            return [
                'ok' => false,
                'message' => 'Gagal terhubung ke Telegram: '.$desc,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Koneksi error: '.SecuritySanitizer::friendlyError($e, 'Tidak dapat menghubungi server Telegram saat ini.', [$token]),
            ];
        }
    }

    /**
     * Kirim pesan teks ringan ke grup/chat Telegram operasional (aman & non-blocking).
     */
    public function sendTelegramText(string $text, string $parseMode = 'HTML'): bool
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '' || trim($text) === '') {
            return false;
        }

        try {
            $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => $parseMode,
                'disable_web_page_preview' => true,
            ]);

            return $resp->successful() && ($resp->json('ok') === true);
        } catch (Throwable) {
            return false;
        }
    }

    public function restoreFromTelegram(string $telegramFileId, string $targetRelativePath): bool
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        if ($token === '' || $telegramFileId === '') {
            return false;
        }

        try {
            $meta = Http::connectTimeout(15)
                ->timeout(20)
                ->withOptions($this->telegramCurlOptions())
                ->get("https://api.telegram.org/bot{$token}/getFile", [
                    'file_id' => $telegramFileId,
                ]);

            $filePath = $meta->json('result.file_path');
            if (! $filePath) {
                return false;
            }

            $binary = Http::connectTimeout(15)
                ->timeout(30)
                ->withOptions($this->telegramCurlOptions())
                ->get("https://api.telegram.org/file/bot{$token}/{$filePath}");
            if (! $binary->successful()) {
                return false;
            }

            $absPath = public_path($targetRelativePath);
            $dir = dirname($absPath);
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }

            file_put_contents($absPath, $binary->body());
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function toBase64DataUri(string|array|null $mediaItem): ?string
    {
        if (is_array($mediaItem)) {
            $relativePath = $mediaItem['local_path'] ?? ($mediaItem[0]['local_path'] ?? null);
        } else {
            $relativePath = $mediaItem;
        }

        if (! $relativePath || ! is_string($relativePath)) {
            return null;
        }

        $clean = ltrim(trim($relativePath), '/');
        if (preg_match('#^https?://#i', $clean)) {
            $publicPos = stripos($clean, '/uploads/');
            $clean = $publicPos !== false ? ltrim(substr($clean, $publicPos + 1), '/') : '';
        }

        if ($clean === '') {
            return null;
        }

        $absPath = public_path($clean);
        if (! is_file($absPath) || ! is_readable($absPath)) {
            return null;
        }

        $raw = @file_get_contents($absPath);
        if ($raw === false || $raw === '') {
            return null;
        }

        $imageInfo = @getimagesize($absPath);
        $mime = is_array($imageInfo) && ! empty($imageInfo['mime'])
            ? strtolower((string) $imageInfo['mime'])
            : strtolower((string) (@mime_content_type($absPath) ?: 'image/jpeg'));

        if ($mime === 'image/x-png') {
            $mime = 'image/png';
        } elseif ($mime === 'image/jpg' || $mime === 'image/pjpeg') {
            $mime = 'image/jpeg';
        }

        // DomPDF tidak selalu mendukung WebP secara native; konversi ke PNG bila GD mendukung
        if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($absPath);
            if ($img !== false) {
                ob_start();
                imagealphablending($img, false);
                imagesavealpha($img, true);
                imagepng($img);
                $pngData = ob_get_clean();
                imagedestroy($img);
                if (is_string($pngData) && $pngData !== '') {
                    return 'data:image/png;base64,'.base64_encode($pngData);
                }
            }
        }

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true) && function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($raw);
            if ($img !== false) {
                ob_start();
                imagealphablending($img, false);
                imagesavealpha($img, true);
                imagepng($img);
                $pngData = ob_get_clean();
                imagedestroy($img);
                if (is_string($pngData) && $pngData !== '') {
                    return 'data:image/png;base64,'.base64_encode($pngData);
                }
            }
        }

        return "data:{$mime};base64,".base64_encode($raw);
    }

    public function isTelegramConfigured(): bool
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        return $token !== '' && $chatId !== '';
    }

    /**
     * Unggah dokumen langsung dari temporary path PHP ke Telegram Cloud (sendDocument)
     * tanpa menyimpan salinan fisik di disk hosting.
     *
     * @return array{telegram_file_id: string, file_name: string, file_size: int}
     */
    public function uploadDocumentDirectToTelegram(UploadedFile $file, string $caption = ''): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '') {
            throw new RuntimeException('Bot Token dan Chat ID Telegram wajib diatur di Master Pengaturan → Telegram sebelum mengunggah PDF.');
        }

        $tmpPath = $file->getRealPath();
        if (! $tmpPath || ! is_file($tmpPath)) {
            throw new RuntimeException('File sementara PDF tidak ditemukan di server.');
        }

        $originalName = $file->getClientOriginalName() ?: 'dokumen.pdf';
        $fallbackSize = (int) ($file->getSize() ?: filesize($tmpPath));
        $binary = @file_get_contents($tmpPath);
        if ($binary === false) {
            throw new RuntimeException('Gagal membaca file sementara PDF untuk diunggah ke Telegram.');
        }

        $response = Http::connectTimeout(15)
            ->timeout(45)
            ->withOptions($this->telegramCurlOptions())
            ->attach('document', $this->prepareAttachPayload($binary), $originalName)
            ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                'chat_id' => $chatId,
                'caption' => Str::limit($caption ?: 'Arsip Surat KDKMP Desa Lawatan', 950),
            ]);

        if (! $response->successful() || ! ($response->json('ok') ?? false)) {
            $desc = $response->json('description') ?: ('HTTP '.$response->status());
            throw new RuntimeException('Gagal mengunggah PDF ke Telegram Cloud: '.$desc);
        }

        $fileId = (string) ($response->json('result.document.file_id') ?? '');
        if ($fileId === '') {
            throw new RuntimeException('Telegram tidak mengembalikan file_id dokumen.');
        }

        $tgSize = (int) ($response->json('result.document.file_size') ?? 0);

        return [
            'telegram_file_id' => $fileId,
            'file_name' => $originalName,
            'file_size' => $tgSize > 0 ? $tgSize : $fallbackSize,
        ];
    }

    /**
     * Unggah foto base64 langsung dari memori ke Telegram Bot API (sendPhoto)
     * tanpa menulis salinan file ke disk hosting.
     *
     * @return array{local_path: null, telegram_file_id: string, original_name: string, mime_type: string}
     */
    public function uploadBase64PhotoDirectToTelegram(
        string $dataUrl,
        string $caption = '',
        ?string $originalName = null,
        ?array $watermarkLines = null,
        int $maxBytes = 1048576
    ): array {
        [$binary, $ext, $mimeType] = $this->decodeImageDataUrl($dataUrl);

        if ($watermarkLines !== null && ! empty($watermarkLines)) {
            $binary = $this->applyAttendanceWatermark($binary, $watermarkLines, $maxBytes);
            $ext = 'jpg';
            $mimeType = 'image/jpeg';
        } elseif (strlen($binary) > $maxBytes) {
            $binary = $this->compressImageToMaxBytes($binary, $maxBytes);
            $ext = 'jpg';
            $mimeType = 'image/jpeg';
        }

        $filename = $originalName ?: (Str::uuid()->toString().'.'.$ext);
        $uploaded = $this->uploadBinaryPhotoToTelegram($binary, $filename, $caption);

        return [
            'local_path' => null,
            'telegram_file_id' => $uploaded['file_id'],
            'message_id' => $uploaded['message_id'],
            'original_name' => $filename,
            'mime_type' => $mimeType,
            'file_size' => $uploaded['file_size'],
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    public function decodeImageDataUrl(string $dataUrl): array
    {
        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', $dataUrl, $matches)) {
            throw new RuntimeException('Format gambar base64 tidak valid.');
        }

        $extRaw = strtolower($matches[1]);
        $ext = $extRaw === 'jpeg' ? 'jpg' : $extRaw;
        $mimeType = $ext === 'jpg' ? 'image/jpeg' : "image/{$ext}";
        $binary = base64_decode($matches[2], true);
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Gagal mendekode konten gambar.');
        }

        return [$binary, $ext, $mimeType];
    }

    /**
     * Kompres dan ubah ukuran gambar menggunakan PHP GD agar ukuran <= $maxBytes (default 1 MB).
     */
    public function compressImageToMaxBytes(string $rawBinary, int $maxBytes = 1048576, int $maxWidth = 1600): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return $rawBinary;
        }

        $src = @imagecreatefromstring($rawBinary);
        if ($src === false) {
            return $rawBinary;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $working = $src;

        if (max($origW, $origH) > $maxWidth && $origW > 0 && $origH > 0) {
            if ($origW >= $origH) {
                $newW = $maxWidth;
                $newH = max(1, (int) round(($origH / $origW) * $newW));
            } else {
                $newH = $maxWidth;
                $newW = max(1, (int) round(($origW / $origH) * $newH));
            }
            $resized = imagecreatetruecolor($newW, $newH);
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
            imagedestroy($src);
            $working = $resized;
        }

        $encoded = $rawBinary;
        foreach ([88, 80, 72, 64, 55, 45] as $quality) {
            ob_start();
            imagejpeg($working, null, $quality);
            $candidate = (string) ob_get_clean();
            if ($candidate !== '') {
                $encoded = $candidate;
                if (strlen($encoded) <= $maxBytes) {
                    imagedestroy($working);

                    return $encoded;
                }
            }
        }

        // Jika masih > 1 MB, perkecil dimensi bertahap
        for ($step = 0; $step < 3 && strlen($encoded) > $maxBytes; $step++) {
            $curW = imagesx($working);
            $curH = imagesy($working);
            $nextW = max(320, (int) round($curW * 0.75));
            $nextH = max(240, (int) round($curH * 0.75));
            $smaller = imagecreatetruecolor($nextW, $nextH);
            imagecopyresampled($smaller, $working, 0, 0, 0, 0, $nextW, $nextH, $curW, $curH);
            imagedestroy($working);
            $working = $smaller;

            ob_start();
            imagejpeg($working, null, 60);
            $candidate = (string) ob_get_clean();
            if ($candidate !== '') {
                $encoded = $candidate;
            }
        }

        imagedestroy($working);

        return $encoded;
    }

    /**
     * Bakar banner watermark permanen di bagian bawah foto presensi (PHP GD) lalu kompres <= $maxBytes.
     */
    public function applyAttendanceWatermark(string $rawBinary, array $stampLines, int $maxBytes = 1048576): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return $rawBinary;
        }

        $src = @imagecreatefromstring($rawBinary);
        if ($src === false) {
            return $rawBinary;
        }

        $origW = max(1, imagesx($src));
        $origH = max(1, imagesy($src));

        // Pastikan lebar minimal 640px & maksimal 1280px agar teks watermark terbaca jelas
        $targetW = $origW < 640 ? 640 : ($origW > 1280 ? 1280 : $origW);
        $targetH = $origW < 640 && $origH < 320
            ? 480
            : max(360, (int) round(($origH / $origW) * $targetW));

        $canvas = imagecreatetruecolor($targetW, $targetH);
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
        imagedestroy($src);

        $lines = array_values(array_filter(array_map(fn ($l) => trim((string) $l), $stampLines)));
        if (! empty($lines)) {
            $lineHeight = 18;
            $paddingY = 12;
            $paddingX = 16;
            $bannerHeight = min($targetH - 10, (count($lines) * $lineHeight) + ($paddingY * 2));
            $yStart = max(0, $targetH - $bannerHeight);

            imagealphablending($canvas, true);
            $bgOverlay = imagecolorallocatealpha($canvas, 10, 25, 35, 32);
            imagefilledrectangle($canvas, 0, $yStart, $targetW, $targetH, $bgOverlay);

            $accentGreen = imagecolorallocate($canvas, 22, 163, 74);
            imagefilledrectangle($canvas, 0, $yStart, $targetW, $yStart + 2, $accentGreen);

            $white = imagecolorallocate($canvas, 255, 255, 255);
            $emeraldLight = imagecolorallocate($canvas, 167, 243, 208);

            foreach ($lines as $idx => $text) {
                $y = $yStart + $paddingY + ($idx * $lineHeight);
                if ($y + 12 > $targetH) {
                    break;
                }
                $font = $idx === 0 ? 4 : 3;
                $color = ($idx === 0 || str_contains($text, '#VERIF-')) ? $emeraldLight : $white;
                // Truncate safely if ultra-long
                $maxChars = max(20, (int) floor(($targetW - ($paddingX * 2)) / imagefontwidth($font)));
                $cleanText = substr(preg_replace('/[^\x20-\x7E]/', ' ', $text) ?: $text, 0, $maxChars);
                imagestring($canvas, $font, $paddingX, $y, $cleanText, $color);
            }
        }

        ob_start();
        imagejpeg($canvas, null, 88);
        $watermarkedBinary = (string) ob_get_clean();
        imagedestroy($canvas);

        if ($watermarkedBinary === '') {
            return $rawBinary;
        }

        return strlen($watermarkedBinary) > $maxBytes
            ? $this->compressImageToMaxBytes($watermarkedBinary, $maxBytes)
            : $watermarkedBinary;
    }

    /**
     * Unggah foto atau dokumen PDF biner langsung dari memori ke Telegram Bot API.
     *
     * @return array{file_id: string, message_id: ?int, file_size: int, chat_id: string}
     */
    public function uploadBinaryToTelegram(string $binary, string $filename = 'file.bin', string $caption = '', bool $asDocument = false): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '') {
            throw new RuntimeException('Bot Token dan Chat ID Telegram wajib diatur di Master Pengaturan → Telegram.');
        }

        $fallbackSize = strlen($binary);
        $endpoint = $asDocument ? 'sendDocument' : 'sendPhoto';
        $field = $asDocument ? 'document' : 'photo';
        $url = "https://api.telegram.org/bot{$token}/{$endpoint}";
        $formData = [
            'chat_id' => $chatId,
            'caption' => Str::limit($caption ?: 'Media KDKMP Desa Lawatan', 950),
        ];

        $attempts = 0;
        while (true) {
            $attempts++;
            try {
                $response = Http::connectTimeout(15)
                    ->timeout(45)
                    ->withOptions($this->telegramCurlOptions())
                    ->attach($field, $this->prepareAttachPayload($binary), $filename)
                    ->post($url, $formData);
                break;
            } catch (ConnectionException $e) {
                $errMsg = $e->getMessage();
                $safeMsg = SecuritySanitizer::maskSensitive($errMsg, [$token]);
                $isTimeout = stripos($errMsg, 'cURL error 28') !== false
                    || stripos($errMsg, 'timed out') !== false
                    || stripos($errMsg, 'timeout') !== false;
                $isSsl35 = stripos($errMsg, 'cURL error 35') !== false
                    || stripos($errMsg, 'SSL protocol error') !== false;

                \Illuminate\Support\Facades\Log::warning("Gagal koneksi saat upload Telegram {$endpoint}", [
                    'attempt' => $attempts,
                    'is_timeout' => $isTimeout,
                    'is_ssl_error_35' => $isSsl35,
                    'error' => $safeMsg,
                ]);

                // Retry maksimal 1x hanya untuk timeout (cURL 28), BUKAN cURL 35 agar mencegah duplikasi foto di Telegram
                if ($isTimeout && ! $isSsl35 && $attempts < 2) {
                    usleep(300000);
                    continue;
                }

                throw new ConnectionException('Koneksi ke Telegram gagal: '.$safeMsg, $e->getCode(), $e);
            }
        }

        if (! $response->successful() || ! ($response->json('ok') ?? false)) {
            $desc = SecuritySanitizer::maskSensitive((string) ($response->json('description') ?: ('HTTP '.$response->status())), [$token]);
            throw new RuntimeException('Gagal mengunggah berkas ke Telegram: '.$desc);
        }

        if ($asDocument) {
            $fileId = (string) ($response->json('result.document.file_id') ?? '');
            $tgSize = (int) ($response->json('result.document.file_size') ?? 0);
        } else {
            $photos = $response->json('result.photo') ?? [];
            $largest = ! empty($photos) ? end($photos) : null;
            $fileId = (string) ($largest['file_id'] ?? $response->json('result.document.file_id') ?? '');
            $tgSize = (int) ($largest['file_size'] ?? $response->json('result.document.file_size') ?? 0);
        }

        if ($fileId === '') {
            throw new RuntimeException('Telegram tidak mengembalikan file_id berkas.');
        }

        $messageId = $response->json('result.message_id') ? (int) $response->json('result.message_id') : null;

        return [
            'file_id' => $fileId,
            'message_id' => $messageId,
            'file_size' => $tgSize > 0 ? $tgSize : $fallbackSize,
            'chat_id' => $chatId,
        ];
    }

    /**
     * Unggah foto biner langsung dari memori ke Telegram Bot API (sendPhoto).
     *
     * @return array{file_id: string, message_id: ?int, file_size: int, chat_id: string}
     */
    public function uploadBinaryPhotoToTelegram(string $binary, string $filename = 'photo.jpg', string $caption = ''): array
    {
        return $this->uploadBinaryToTelegram($binary, $filename, $caption, false);
    }

    /**
     * Siapkan payload untuk Http::attach() agar berkas > 2 MB tidak memicu php://temp
     * default Guzzle menulis file sementara ke direktori temp sistem yang terkunci izinnya.
     *
     * @return string|resource
     */
    private function prepareAttachPayload(string $binary)
    {
        if (strlen($binary) < 1572864) {
            return $binary;
        }

        $maxMem = max(20 * 1024 * 1024, strlen($binary) + 1024);
        $stream = @fopen("php://temp/maxmemory:{$maxMem}", 'r+b');
        if (! is_resource($stream)) {
            $stream = @fopen('php://memory', 'r+b');
        }

        if (is_resource($stream)) {
            fwrite($stream, $binary);
            rewind($stream);

            return $stream;
        }

        return $binary;
    }

    /**
     * Validasi, kompres foto (<= 2 MB, maks. dimensi terpanjang 1600px via PHP GD), validasi PDF <= 5 MB,
     * kirim ke Telegram Cloud (tanpa meninggalkan file sampah di disk), dan kembalikan metadata gabungan.
     *
     * @param  UploadedFile[]  $uploadedFiles
     * @return array{files: array<int, array<string, mixed>>, added_count: int, total_size: int}
     */
    public function processExternalProofUploads(
        array $existingFiles,
        array $uploadedFiles,
        string $caption,
        string $uploaderName = '',
        int $maxFiles = 5
    ): array {
        $existingFiles = array_values(array_filter($existingFiles, fn ($f) => is_array($f) && ! empty($f['file_id'])));
        $incoming = array_values(array_filter($uploadedFiles, fn ($f) => $f instanceof UploadedFile && $f->isValid()));

        if (empty($incoming)) {
            throw ValidationException::withMessages([
                'proof_files' => 'Silakan pilih minimal 1 file bukti (JPG, PNG, WEBP, atau PDF).',
            ]);
        }

        $remainingSlots = $maxFiles - count($existingFiles);
        if ($remainingSlots <= 0 || count($incoming) > $remainingSlots) {
            throw ValidationException::withMessages([
                'proof_files' => "Maksimal {$maxFiles} file per transaksi. Sisa kuota unggah: ".max(0, $remainingSlots).' file.',
            ]);
        }

        $maxPhotoPreBytes = 10 * 1024 * 1024; // 10 MB sebelum kompresi
        $maxPhotoFinalBytes = 2 * 1024 * 1024; // 2.097.152 bytes
        $maxPdfBytes = 5 * 1024 * 1024; // 5.242.880 bytes
        $allowedImages = ['jpg', 'jpeg', 'png', 'webp'];

        $merged = $existingFiles;
        $addedCount = 0;

        foreach ($incoming as $index => $file) {
            $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: ''));
            $origName = $file->getClientOriginalName() ?: ('bukti_'.($index + 1).'.'.$ext);
            $rawSize = (int) ($file->getSize() ?: 0);

            if ($ext === 'pdf') {
                if ($rawSize > $maxPdfBytes) {
                    throw ValidationException::withMessages([
                        'proof_files' => "Ukuran file PDF \"{$origName}\" melebihi batas maksimal 5 MB.",
                    ]);
                }
                $binary = @file_get_contents($file->getRealPath());
                if ($binary === false || $binary === '') {
                    throw new RuntimeException("Gagal membaca isi PDF \"{$origName}\".");
                }
                $safeName = (preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME)) ?: 'bukti').'.pdf';
                $tg = $this->uploadBinaryToTelegram($binary, $safeName, $caption, true);
                @unlink($file->getRealPath());

                $merged[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'pdf',
                    'original_name' => $origName,
                    'mime_type' => 'application/pdf',
                    'file_id' => $tg['file_id'],
                    'message_id' => $tg['message_id'],
                    'chat_id' => $tg['chat_id'],
                    'file_size' => (int) $tg['file_size'],
                    'uploaded_by' => $uploaderName,
                    'uploaded_at' => now('Asia/Jakarta')->toIso8601String(),
                ];
                $addedCount++;
                continue;
            }

            if (! in_array($ext, $allowedImages, true)) {
                throw ValidationException::withMessages([
                    'proof_files' => "Format file \"{$origName}\" tidak didukung. Gunakan JPG, JPEG, PNG, WEBP, atau PDF.",
                ]);
            }

            if ($rawSize > $maxPhotoPreBytes) {
                throw ValidationException::withMessages([
                    'proof_files' => "Ukuran foto mentah \"{$origName}\" melebihi batas maksimal 10 MB sebelum kompresi.",
                ]);
            }

            $rawBinary = @file_get_contents($file->getRealPath());
            if ($rawBinary === false || $rawBinary === '') {
                throw new RuntimeException("Gagal membaca berkas foto \"{$origName}\".");
            }

            $compressed = $this->compressImageToMaxBytes($rawBinary, $maxPhotoFinalBytes, 1600);
            if (strlen($compressed) > $maxPhotoFinalBytes) {
                throw ValidationException::withMessages([
                    'proof_files' => "Foto \"{$origName}\" tetap melebihi 2 MB setelah kompresi.",
                ]);
            }

            $safeName = (preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME)) ?: 'bukti').'.jpg';
            $tg = $this->uploadBinaryToTelegram($compressed, $safeName, $caption, false);
            @unlink($file->getRealPath());

            $merged[] = [
                'id' => (string) Str::uuid(),
                'type' => 'image',
                'original_name' => $origName,
                'mime_type' => 'image/jpeg',
                'file_id' => $tg['file_id'],
                'message_id' => $tg['message_id'],
                'chat_id' => $tg['chat_id'],
                'file_size' => (int) $tg['file_size'],
                'uploaded_by' => $uploaderName,
                'uploaded_at' => now('Asia/Jakarta')->toIso8601String(),
            ];
            $addedCount++;
        }

        $totalSize = (int) array_sum(array_map(fn ($f) => (int) ($f['file_size'] ?? 0), $merged));

        return [
            'files' => $merged,
            'added_count' => $addedCount,
            'total_size' => $totalSize,
        ];
    }

    /**
     * Validasi & kompres foto UMKM menggunakan PHP GD (maks. 1280px, ukuran akhir <= 1 MB),
     * lalu unggah ke Telegram Cloud tanpa menyimpan permanen di disk lokal.
     *
     * @param  UploadedFile[]  $uploadedFiles
     * @return array{photos: array<int, array<string, mixed>>, added_count: int, total_size: int}
     */
    public function processUmkmPhotoUploads(
        array $existingPhotos,
        array $uploadedFiles,
        string $caption,
        int $maxFiles = 5
    ): array {
        $existingPhotos = array_values(array_filter($existingPhotos, fn ($f) => is_array($f) && ! empty($f['file_id'])));
        $incoming = array_values(array_filter($uploadedFiles, fn ($f) => $f instanceof UploadedFile && $f->isValid()));

        if (empty($incoming)) {
            return [
                'photos' => $existingPhotos,
                'added_count' => 0,
                'total_size' => (int) array_sum(array_map(fn ($f) => (int) ($f['file_size'] ?? 0), $existingPhotos)),
            ];
        }

        $remainingSlots = $maxFiles - count($existingPhotos);
        if ($remainingSlots <= 0 || count($incoming) > $remainingSlots) {
            throw ValidationException::withMessages([
                'photos' => "Maksimal {$maxFiles} foto per UMKM. Sisa kuota unggah: ".max(0, $remainingSlots).' foto.',
            ]);
        }

        $maxPreBytes = 10 * 1024 * 1024;
        $maxFinalBytes = 1048576; // <= 1 MB
        $allowedImages = ['jpg', 'jpeg', 'png', 'webp'];
        $merged = $existingPhotos;
        $addedCount = 0;

        foreach ($incoming as $index => $file) {
            $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: ''));
            $origName = $file->getClientOriginalName() ?: ('umkm_'.($index + 1).'.'.$ext);
            $rawSize = (int) ($file->getSize() ?: 0);

            if (! in_array($ext, $allowedImages, true)) {
                throw ValidationException::withMessages([
                    'photos' => "Format file \"{$origName}\" tidak didukung. Gunakan JPG, JPEG, PNG, atau WEBP.",
                ]);
            }

            if ($rawSize > $maxPreBytes) {
                throw ValidationException::withMessages([
                    'photos' => "Ukuran foto mentah \"{$origName}\" melebihi batas 10 MB sebelum kompresi.",
                ]);
            }

            $rawBinary = @file_get_contents($file->getRealPath());
            if ($rawBinary === false || $rawBinary === '') {
                throw new RuntimeException("Gagal membaca berkas foto \"{$origName}\".");
            }

            $compressed = $this->compressImageToMaxBytes($rawBinary, $maxFinalBytes, 1280);
            if (strlen($compressed) > $maxFinalBytes) {
                throw ValidationException::withMessages([
                    'photos' => "Foto \"{$origName}\" tetap melebihi 1 MB setelah kompresi.",
                ]);
            }

            $safeName = (preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME)) ?: 'umkm').'.jpg';
            $tg = $this->uploadBinaryPhotoToTelegram($compressed, $safeName, $caption);
            @unlink($file->getRealPath());

            $merged[] = [
                'id' => (string) Str::uuid(),
                'original_name' => $origName,
                'mime_type' => 'image/jpeg',
                'file_id' => $tg['file_id'],
                'message_id' => $tg['message_id'],
                'chat_id' => $tg['chat_id'],
                'file_size' => (int) $tg['file_size'],
                'uploaded_at' => now('Asia/Jakarta')->toIso8601String(),
            ];
            $addedCount++;
        }

        $totalSize = (int) array_sum(array_map(fn ($f) => (int) ($f['file_size'] ?? 0), $merged));

        return [
            'photos' => $merged,
            'added_count' => $addedCount,
            'total_size' => $totalSize,
        ];
    }

    public function deleteTelegramMessage(?string $chatId, ?int $messageId): bool
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $targetChat = trim((string) ($chatId ?: $this->configService->get('telegram_chat_id', '')));

        if ($token === '' || $targetChat === '' || ! $messageId) {
            return false;
        }

        try {
            $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/deleteMessage", [
                'chat_id' => $targetChat,
                'message_id' => $messageId,
            ]);

            if (! $resp->successful() || ! ($resp->json('ok') ?? false)) {
                try {
                    \Illuminate\Support\Facades\Log::warning('Gagal menghapus pesan media di Telegram Cloud (mungkin sudah terhapus atau melewati batas 48 jam).', [
                        'chat_id' => $targetChat,
                        'message_id' => $messageId,
                        'status' => $resp->status(),
                        'description' => $resp->json('description'),
                    ]);
                } catch (Throwable) {
                }

                return false;
            }

            return true;
        } catch (Throwable $e) {
            try {
                \Illuminate\Support\Facades\Log::warning('Exception saat menghapus pesan media Telegram Cloud: '.$e->getMessage(), [
                    'chat_id' => $targetChat,
                    'message_id' => $messageId,
                ]);
            } catch (Throwable) {
            }

            return false;
        }
    }

    /**
     * Ambil konten file biner langsung dari Telegram Bot API di sisi server.
     *
     * @return array{body: string, file_path: string, size: int}
     */
    public function streamFileFromTelegram(string $telegramFileId): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $telegramFileId = trim($telegramFileId);
        if ($token === '' || $telegramFileId === '') {
            throw new RuntimeException('Konfigurasi Telegram atau ID file tidak valid.');
        }

        $httpOpts = $this->telegramCurlOptions();
        $pathCacheKey = 'tg_file_path:'.sha1($telegramFileId);
        $cachedPath = Cache::get($pathCacheKey);
        $filePath = is_string($cachedPath) && trim($cachedPath) !== '' ? trim($cachedPath) : '';

        if ($filePath === '') {
            $filePath = $this->fetchTelegramFilePath($token, $telegramFileId, $httpOpts);
            Cache::put($pathCacheKey, $filePath, now()->addMinutes(45));
        }

        $binary = $this->httpGetWithRetry(
            "https://api.telegram.org/file/bot{$token}/{$filePath}",
            [],
            $httpOpts,
            connectTimeout: 15,
            timeout: 60
        );

        // Jika file_path cache ternyata kedaluwarsa lebih cepat di sisi Telegram, segarkan 1 kali
        if (! $binary->successful() && is_string($cachedPath) && $cachedPath !== '') {
            Cache::forget($pathCacheKey);
            $filePath = $this->fetchTelegramFilePath($token, $telegramFileId, $httpOpts);
            Cache::put($pathCacheKey, $filePath, now()->addMinutes(45));

            $binary = $this->httpGetWithRetry(
                "https://api.telegram.org/file/bot{$token}/{$filePath}",
                [],
                $httpOpts,
                connectTimeout: 15,
                timeout: 60
            );
        }

        if (! $binary->successful()) {
            throw new RuntimeException('Gagal mengunduh stream file dari server Telegram (HTTP '.$binary->status().').');
        }

        $body = $binary->body();
        if ($body === '') {
            throw new RuntimeException('Server Telegram mengembalikan file kosong.');
        }

        return [
            'body' => $body,
            'file_path' => $filePath,
            'size' => strlen($body),
            'status' => $binary->status(),
            'content_type' => (string) ($binary->header('Content-Type') ?: ''),
        ];
    }

    /**
     * Unduh file dari Telegram langsung ke file lokal (sink) agar tidak memakai php://temp
     * (menghindari error "Unable to create temporary file" untuk file > 2 MB di XAMPP/cPanel)
     * dan tetap hemat RAM.
     *
     * @return array{file_path: string, size: int, status: int, content_type: string}
     */
    public function streamFileFromTelegramToPath(string $telegramFileId, string $destPath): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $telegramFileId = trim($telegramFileId);
        if ($token === '' || $telegramFileId === '') {
            throw new RuntimeException('Konfigurasi Telegram atau ID file tidak valid.');
        }

        $httpOpts = $this->telegramCurlOptions();
        $pathCacheKey = 'tg_file_path:'.sha1($telegramFileId);
        $cachedPath = Cache::get($pathCacheKey);
        $filePath = is_string($cachedPath) && trim($cachedPath) !== '' ? trim($cachedPath) : '';

        if ($filePath === '') {
            $filePath = $this->fetchTelegramFilePath($token, $telegramFileId, $httpOpts);
            Cache::put($pathCacheKey, $filePath, now()->addMinutes(45));
        }

        $sinkOpts = array_merge($httpOpts, ['sink' => $destPath]);
        $binary = $this->httpGetWithRetry(
            "https://api.telegram.org/file/bot{$token}/{$filePath}",
            [],
            $sinkOpts,
            connectTimeout: 15,
            timeout: 60
        );

        if (! $binary->successful() && is_string($cachedPath) && $cachedPath !== '') {
            @unlink($destPath);
            Cache::forget($pathCacheKey);
            $filePath = $this->fetchTelegramFilePath($token, $telegramFileId, $httpOpts);
            Cache::put($pathCacheKey, $filePath, now()->addMinutes(45));

            $binary = $this->httpGetWithRetry(
                "https://api.telegram.org/file/bot{$token}/{$filePath}",
                [],
                $sinkOpts,
                connectTimeout: 15,
                timeout: 60
            );
        }

        if (! $binary->successful()) {
            @unlink($destPath);
            throw new RuntimeException('Gagal mengunduh stream file dari server Telegram (HTTP '.$binary->status().').');
        }

        clearstatcache(true, $destPath);
        $size = is_file($destPath) ? (int) (@filesize($destPath) ?: 0) : 0;
        if ($size <= 0) {
            @unlink($destPath);
            throw new RuntimeException('Server Telegram mengembalikan file kosong.');
        }

        return [
            'file_path' => $filePath,
            'size' => $size,
            'status' => $binary->status(),
            'content_type' => (string) ($binary->header('Content-Type') ?: ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $httpOpts
     */
    private function fetchTelegramFilePath(string $token, string $telegramFileId, array $httpOpts): string
    {
        $meta = $this->httpGetWithRetry(
            "https://api.telegram.org/bot{$token}/getFile",
            ['file_id' => $telegramFileId],
            $httpOpts,
            connectTimeout: 15,
            timeout: 25
        );

        if (! $meta->successful() || ! ($meta->json('ok') ?? false)) {
            $desc = $meta->json('description') ?: ('HTTP '.$meta->status());
            throw new RuntimeException('Gagal mengambil metadata file Telegram: '.$desc);
        }

        $filePath = trim((string) ($meta->json('result.file_path') ?? ''));
        if ($filePath === '') {
            throw new RuntimeException('Path file Telegram tidak ditemukan.');
        }

        return $filePath;
    }

    /**
     * Opsi cURL eksplisit agar koneksi ke api.telegram.org stabil di XAMPP & shared hosting cPanel
     * (hindari IPv6 macet, negosiasi HTTP/2 bermasalah, dan cURL error 35 TLS 1.3).
     *
     * @return array{curl: array<int, int>}
     */
    private function telegramCurlOptions(): array
    {
        return [
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $httpOpts
     */
    private function httpGetWithRetry(string $url, array $query, array $httpOpts, int $connectTimeout = 15, int $timeout = 30)
    {
        $attempts = 0;
        while (true) {
            $attempts++;
            try {
                return Http::connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->withOptions($httpOpts)
                    ->get($url, $query);
            } catch (ConnectionException $e) {
                if ($attempts >= 2) {
                    throw $e;
                }
                usleep(250000);
            }
        }
    }
}
