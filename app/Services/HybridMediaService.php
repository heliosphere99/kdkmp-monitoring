<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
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
            $existingPath = $item['local_path'] ?? null;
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
            'original_name' => $file->getClientOriginalName(),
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

            $response = Http::timeout(60)
                ->attach($field, $payload, basename($absFilePath))
                ->post("https://api.telegram.org/bot{$token}/{$endpoint}", [
                    'chat_id' => $chatId,
                    'caption' => Str::limit($caption ?: 'Backup KDKMP Desa Lawatan', 950),
                ]);

            if (! $response->successful() || ($response->json('ok') === false)) {
                $desc = $response->json('description') ?: ('HTTP '.$response->status());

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
            return ['ok' => false, 'file_id' => null, 'file_size' => 0, 'message_id' => null, 'chat_id' => $chatId, 'error' => 'Koneksi Telegram error: '.$e->getMessage()];
        }
    }

    public function testTelegramConnection(?string $token = null, ?string $chatId = null): array
    {
        $token = trim((string) ($token ?? $this->configService->get('telegram_bot_token', '')));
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

            return [
                'ok' => false,
                'message' => 'Gagal terhubung ke Telegram: '.($resp->json('description') ?? $resp->status()),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Koneksi error: '.$e->getMessage()];
        }
    }

    public function restoreFromTelegram(string $telegramFileId, string $targetRelativePath): bool
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        if ($token === '' || $telegramFileId === '') {
            return false;
        }

        try {
            $meta = Http::timeout(8)->get("https://api.telegram.org/bot{$token}/getFile", [
                'file_id' => $telegramFileId,
            ]);

            $filePath = $meta->json('result.file_path');
            if (! $filePath) {
                return false;
            }

            $binary = Http::timeout(15)->get("https://api.telegram.org/file/bot{$token}/{$filePath}");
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

        $response = Http::timeout(25)
            ->attach('document', file_get_contents($tmpPath), $originalName)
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
        ?string $originalName = null
    ): array {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '') {
            throw new RuntimeException('Bot Token dan Chat ID Telegram wajib diatur di Master Pengaturan → Telegram.');
        }

        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', $dataUrl, $matches)) {
            throw new RuntimeException('Format gambar selfie base64 tidak valid.');
        }

        $extRaw = strtolower($matches[1]);
        $ext = $extRaw === 'jpeg' ? 'jpg' : $extRaw;
        $mimeType = $ext === 'jpg' ? 'image/jpeg' : "image/{$ext}";
        $binary = base64_decode($matches[2], true);
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Gagal mendekode foto selfie.');
        }

        $filename = $originalName ?: (Str::uuid()->toString().'.'.$ext);
        $fallbackSize = strlen($binary);

        $response = Http::timeout(20)
            ->attach('photo', $binary, $filename)
            ->post("https://api.telegram.org/bot{$token}/sendPhoto", [
                'chat_id' => $chatId,
                'caption' => Str::limit($caption ?: 'Foto Presensi KDKMP Desa Lawatan', 950),
            ]);

        if (! $response->successful() || ! ($response->json('ok') ?? false)) {
            $desc = $response->json('description') ?: ('HTTP '.$response->status());
            throw new RuntimeException('Gagal mengunggah foto presensi ke Telegram: '.$desc);
        }

        $photos = $response->json('result.photo') ?? [];
        $largest = ! empty($photos) ? end($photos) : null;
        $fileId = (string) ($largest['file_id'] ?? $response->json('result.document.file_id') ?? '');
        if ($fileId === '') {
            throw new RuntimeException('Telegram tidak mengembalikan file_id foto presensi.');
        }

        $tgSize = (int) ($largest['file_size'] ?? $response->json('result.document.file_size') ?? 0);

        return [
            'local_path' => null,
            'telegram_file_id' => $fileId,
            'original_name' => $filename,
            'mime_type' => $mimeType,
            'file_size' => $tgSize > 0 ? $tgSize : $fallbackSize,
        ];
    }

    /**
     * Ambil konten file biner langsung dari Telegram Bot API di sisi server.
     *
     * @return array{body: string, file_path: string, size: int}
     */
    public function streamFileFromTelegram(string $telegramFileId): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        if ($token === '' || trim($telegramFileId) === '') {
            throw new RuntimeException('Konfigurasi Telegram atau ID file tidak valid.');
        }

        $meta = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getFile", [
            'file_id' => $telegramFileId,
        ]);

        if (! $meta->successful() || ! ($meta->json('ok') ?? false)) {
            $desc = $meta->json('description') ?: ('HTTP '.$meta->status());
            throw new RuntimeException('Gagal mengambil metadata file Telegram: '.$desc);
        }

        $filePath = (string) ($meta->json('result.file_path') ?? '');
        if ($filePath === '') {
            throw new RuntimeException('Path file Telegram tidak ditemukan.');
        }

        $binary = Http::timeout(25)->get("https://api.telegram.org/file/bot{$token}/{$filePath}");
        if (! $binary->successful()) {
            throw new RuntimeException('Gagal mengunduh stream file dari server Telegram (HTTP '.$binary->status().').');
        }

        $body = $binary->body();

        return [
            'body' => $body,
            'file_path' => $filePath,
            'size' => strlen($body),
        ];
    }
}
