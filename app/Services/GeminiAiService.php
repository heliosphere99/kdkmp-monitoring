<?php

namespace App\Services;

use App\Exceptions\GeminiQuotaExhaustedException;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GeminiAiService
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    public const DAILY_SAFETY_LIMIT = 1000;

    public const API_BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct(
        private DynamicConfigService $configService,
        private HybridMediaService $mediaService
    ) {}

    /**
     * Daftar model bawaan sebelum sinkronisasi pertama dari Google API.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fallbackModels(): array
    {
        return [
            [
                'id' => 'gemini-2.5-flash',
                'display_name' => 'Gemini 2.5 Flash (Rekomendasi Free Tier)',
                'description' => 'Cepat, akurat untuk teks & OCR foto dokumen/struk.',
                'input_token_limit' => 1048576,
                'output_token_limit' => 65536,
            ],
            [
                'id' => 'gemini-2.5-flash-lite',
                'display_name' => 'Gemini 2.5 Flash-Lite',
                'description' => 'Sangat ringan & hemat kuota harian.',
                'input_token_limit' => 1048576,
                'output_token_limit' => 65536,
            ],
            [
                'id' => 'gemini-2.5-pro',
                'display_name' => 'Gemini 2.5 Pro',
                'description' => 'Penalaran kompleks (kuota free tier lebih terbatas).',
                'input_token_limit' => 1048576,
                'output_token_limit' => 65536,
            ],
            [
                'id' => 'gemini-2.0-flash',
                'display_name' => 'Gemini 2.0 Flash',
                'description' => 'Generasi stabil multi-modal.',
                'input_token_limit' => 1048576,
                'output_token_limit' => 8192,
            ],
        ];
    }

    /**
     * Hapus file foto/lampiran sementara dari disk server setelah diproses AI.
     */
    public function deleteTempFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function getDecryptedApiKey(): string
    {
        $raw = trim((string) $this->configService->get('gemini_api_key', ''));
        if ($raw === '') {
            return '';
        }

        try {
            return trim(Crypt::decryptString($raw));
        } catch (Throwable) {
            // Fallback bila sempat tersimpan plaintext saat migrasi manual
            return str_starts_with($raw, 'AIza') ? $raw : '';
        }
    }

    public function hasApiKey(): bool
    {
        return $this->getDecryptedApiKey() !== '';
    }

    public function isFeatureEnabled(): bool
    {
        return (string) $this->configService->get('ai_enabled', '0') === '1'
            && $this->hasApiKey()
            && ! $this->isInQuotaCooldown();
    }

    public function getMaskedApiKey(): string
    {
        $plain = $this->getDecryptedApiKey();
        if ($plain === '') {
            return '';
        }

        $len = strlen($plain);
        if ($len <= 10) {
            return str_repeat('•', max(6, $len));
        }

        return substr($plain, 0, 6).str_repeat('•', max(8, $len - 10)).substr($plain, -4);
    }

    public function isMaskedPlaceholder(?string $value): bool
    {
        $v = trim((string) $value);

        return $v !== '' && (str_contains($v, '•') || str_contains($v, '***'));
    }

    public function getDailySafetyLimit(): int
    {
        $configured = (int) $this->configService->get('ai_daily_request_limit', (string) self::DAILY_SAFETY_LIMIT);

        return $configured > 0 ? $configured : self::DAILY_SAFETY_LIMIT;
    }

    public function getCurrentCycleDate(): string
    {
        return Carbon::now('America/Los_Angeles')->toDateString();
    }

    public function getTodayUsageCount(): int
    {
        $cycleDate = $this->getCurrentCycleDate();
        $storedDate = trim((string) $this->configService->get('ai_daily_request_date', ''));

        if ($storedDate !== $cycleDate) {
            return 0;
        }

        return max(0, (int) $this->configService->get('ai_daily_request_count', '0'));
    }

    /**
     * Bersihkan seluruh pola API Key (?key=..., x-goog-api-key, AIza...) sebelum tampil di UI atau log.
     */
    public function sanitizeErrorMessage(string $message, ?string $rawKey = null): string
    {
        $candidates = array_filter([
            trim((string) $rawKey),
            $this->getDecryptedApiKey(),
        ], fn (string $k) => strlen($k) >= 4);

        $sanitized = $message;
        foreach ($candidates as $secret) {
            $encoded = urlencode($secret);
            if ($encoded !== $secret) {
                $sanitized = str_replace($encoded, '***HIDDEN***', $sanitized);
            }
        }

        return SecuritySanitizer::maskSensitive($sanitized, $candidates);
    }

    public function getQuotaExhaustedUntil(): ?Carbon
    {
        $raw = trim((string) $this->configService->get('ai_quota_exhausted_until', ''));
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->setTimezone('Asia/Jakarta');
        } catch (Throwable) {
            return null;
        }
    }

    public function isInQuotaCooldown(): bool
    {
        $until = $this->getQuotaExhaustedUntil();

        return $until !== null && now('Asia/Jakarta')->lt($until);
    }

    /**
     * Hitung jadwal reset berikutnya: 00:00 America/Los_Angeles -> WIB (Asia/Jakarta).
     */
    public function calculateNextQuotaResetAt(): Carbon
    {
        return Carbon::now('America/Los_Angeles')
            ->addDay()
            ->startOfDay()
            ->setTimezone('Asia/Jakarta');
    }

    public function formatRemainingHhMm(?CarbonInterface $until): string
    {
        if (! $until) {
            return '00:00';
        }

        $now = now('Asia/Jakarta');
        $seconds = max(0, $now->diffInSeconds($until, false));
        if ($seconds <= 0) {
            return '00:00';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        if ($hours === 0 && $minutes === 0) {
            $minutes = 1;
        }

        return sprintf('%02d:%02d', $hours, $minutes);
    }

    /**
     * Daftar model tersimpan dari cache/DB atau fallback bawaan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAvailableModels(): array
    {
        $raw = (string) $this->configService->get('gemini_models_cache', '[]');
        $decoded = json_decode($raw, true);

        if (is_array($decoded) && count($decoded) > 0) {
            return array_values(array_filter($decoded, fn ($m) => is_array($m) && ! empty($m['id'])));
        }

        return self::fallbackModels();
    }

    /**
     * Status konfigurasi lengkap untuk UI Pengaturan & guard modul lain.
     *
     * @return array<string, mixed>
     */
    public function getStatusPayload(): array
    {
        $enabled = (string) $this->configService->get('ai_enabled', '0') === '1';
        $hasKey = $this->hasApiKey();
        $model = trim((string) $this->configService->get('gemini_model', self::DEFAULT_MODEL)) ?: self::DEFAULT_MODEL;
        $until = $this->getQuotaExhaustedUntil();
        $inCooldown = $until !== null && now('Asia/Jakarta')->lt($until);
        $remainingSeconds = $inCooldown ? max(0, now('Asia/Jakarta')->diffInSeconds($until, false)) : 0;

        $models = $this->getAvailableModels();
        if (! collect($models)->contains(fn ($m) => ($m['id'] ?? '') === $model)) {
            array_unshift($models, [
                'id' => $model,
                'display_name' => $model,
                'description' => 'Model aktif tersimpan.',
                'input_token_limit' => null,
                'output_token_limit' => null,
            ]);
        }

        $usageStats = $this->getUsageStatistics();

        return [
            'ai_enabled' => $enabled,
            'ai_ready' => $enabled && $hasKey && ! $inCooldown,
            'has_api_key' => $hasKey,
            'masked_api_key' => $this->getMaskedApiKey(),
            'gemini_model' => $model,
            'models' => $models,
            'models_synced_count' => count($models),
            'daily_request_count' => $this->getTodayUsageCount(),
            'daily_request_limit' => $this->getDailySafetyLimit(),
            'daily_request_date' => $usageStats['cycle_date'],
            'cycle_reset_label' => $usageStats['next_reset_wib'],
            'today_stats' => $usageStats['today'],
            'cumulative_28d' => $usageStats['cumulative_28d'],
            'is_quota_exhausted' => $inCooldown,
            'exhausted_until_iso' => $until?->toIso8601String(),
            'reset_time_wib' => $until ? $until->format('H.i').' WIB ('.$until->format('d/m/Y').')' : null,
            'remaining_hhmm' => $inCooldown ? $this->formatRemainingHhMm($until) : '00:00',
            'remaining_seconds' => $remainingSeconds,
        ];
    }

    public function saveConfiguration(array $data, User $actor): void
    {
        $updates = [
            'gemini_model' => trim((string) ($data['gemini_model'] ?? self::DEFAULT_MODEL)) ?: self::DEFAULT_MODEL,
            'ai_enabled' => ! empty($data['ai_enabled']) ? '1' : '0',
        ];

        if (isset($data['ai_daily_request_limit'])) {
            $limit = max(10, min(10000, (int) $data['ai_daily_request_limit']));
            $updates['ai_daily_request_limit'] = (string) $limit;
        }

        $rawInputKey = trim((string) ($data['gemini_api_key'] ?? ''));
        $keyUpdated = false;
        if ($rawInputKey !== '' && ! $this->isMaskedPlaceholder($rawInputKey)) {
            $this->configService->set('gemini_api_key', Crypt::encryptString($rawInputKey), 'encrypted', 'ai');
            $keyUpdated = true;
        }

        // Jika Manajer mengaktifkan AI secara manual via simpan form & masa cooldown sudah lewat, bersihkan penanda
        if ($updates['ai_enabled'] === '1' && ! $this->isInQuotaCooldown()) {
            $updates['ai_quota_exhausted_until'] = '';
        }

        $this->configService->setMany($updates, 'ai');

        $desc = 'Memperbarui konfigurasi Gemini AI (Model: '.$updates['gemini_model'].', Status: '.($updates['ai_enabled'] === '1' ? 'Aktif' : 'Nonaktif').')';
        if ($keyUpdated) {
            $desc .= ' beserta API Key baru terenkripsi';
        }
        ActivityLogger::log('EDIT_MASTER', 'Pengaturan', $desc, $actor);
    }

    public function deleteApiKey(User $actor): void
    {
        $this->configService->setMany([
            'gemini_api_key' => '',
            'ai_enabled' => '0',
            'ai_quota_exhausted_until' => '',
        ], 'ai');

        ActivityLogger::log('EDIT_MASTER', 'Pengaturan', 'Menghapus Gemini API Key dan menonaktifkan fitur AI', $actor);
    }

    public function reactivateManually(User $actor): array
    {
        if (! $this->hasApiKey()) {
            throw new RuntimeException('Gemini API Key belum tersimpan. Isi API Key terlebih dahulu sebelum mengaktifkan AI.');
        }

        $updates = [
            'ai_enabled' => '1',
            'ai_quota_exhausted_until' => '',
        ];

        // Jika sebelumnya terhenti karena limit pengaman harian lokal, reset ulang agar Manajer dapat melanjutkan
        if ($this->getTodayUsageCount() >= $this->getDailySafetyLimit()) {
            $updates['ai_daily_request_count'] = '0';
            $updates['ai_daily_request_date'] = now('Asia/Jakarta')->toDateString();
        }

        $this->configService->setMany($updates, 'ai');
        ActivityLogger::log('EDIT_MASTER', 'Pengaturan', 'Mengaktifkan kembali fitur Gemini AI secara manual', $actor);

        return $this->getStatusPayload();
    }

    /**
     * Muat daftar model resmi yang mendukung generateContent dari Google Gemini API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchOfficialModels(?string $overrideApiKey = null, ?User $actor = null): array
    {
        $apiKey = $this->resolveEffectiveApiKey($overrideApiKey);
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API Key belum diisi atau tersimpan. Masukkan API Key Google AI Studio terlebih dahulu.');
        }

        $response = $this->executeGeminiRequest(
            fn () => $this->geminiHttpClient($apiKey)->get(self::API_BASE.'/models', [
                'pageSize' => 100,
            ]),
            'Daftar Model Resmi',
            $apiKey,
            $actor
        );

        $rawModels = $response->json('models');
        if (! is_array($rawModels)) {
            throw new RuntimeException('Respons daftar model dari Google Gemini tidak valid.');
        }

        $filtered = [];
        foreach ($rawModels as $m) {
            if (! is_array($m)) {
                continue;
            }
            $methods = $m['supportedGenerationMethods'] ?? [];
            if (! is_array($methods) || ! in_array('generateContent', $methods, true)) {
                continue;
            }

            $rawName = (string) ($m['name'] ?? '');
            $id = str_starts_with($rawName, 'models/') ? substr($rawName, 7) : $rawName;
            if ($id === '' || ! str_contains($id, 'gemini')) {
                continue;
            }

            $filtered[] = [
                'id' => $id,
                'display_name' => (string) ($m['displayName'] ?? $id),
                'description' => (string) ($m['description'] ?? ''),
                'input_token_limit' => isset($m['inputTokenLimit']) ? (int) $m['inputTokenLimit'] : null,
                'output_token_limit' => isset($m['outputTokenLimit']) ? (int) $m['outputTokenLimit'] : null,
            ];
        }

        if (count($filtered) === 0) {
            throw new RuntimeException('Tidak ditemukan model Gemini yang mendukung generateContent pada API Key ini.');
        }

        usort($filtered, function (array $a, array $b) {
            $score = static function (string $id): int {
                if ($id === 'gemini-2.5-flash') {
                    return 0;
                }
                if (str_starts_with($id, 'gemini-2.5-flash-lite')) {
                    return 1;
                }
                if (str_starts_with($id, 'gemini-2.5-')) {
                    return 2;
                }
                if (str_starts_with($id, 'gemini-2.0-flash')) {
                    return 3;
                }

                return 4;
            };

            $cmp = $score($a['id']) <=> $score($b['id']);

            return $cmp !== 0 ? $cmp : strcmp($a['id'], $b['id']);
        });

        $this->configService->set('gemini_models_cache', json_encode($filtered), 'json', 'ai');

        return $filtered;
    }

    /**
     * Panggilan terpusat ke Google Gemini generateContent dengan pelacakan kuota & auto-shutoff.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function generateContent(array|string $promptOrContents, array $options = []): array
    {
        $allowWhenDisabled = (bool) ($options['allow_when_disabled'] ?? false);
        $actor = $options['actor'] ?? auth()->user();
        $actorUser = $actor instanceof User ? $actor : null;

        if ($this->isInQuotaCooldown()) {
            $until = $this->getQuotaExhaustedUntil() ?? $this->calculateNextQuotaResetAt();
            throw new GeminiQuotaExhaustedException(
                'Kuota harian AI habis. Fitur AI dimatikan sementara hingga '.$until->format('H.i').' WIB.',
                $until,
                $this->formatRemainingHhMm($until),
                $until->format('H.i').' WIB',
                'COOLDOWN_ACTIVE'
            );
        }

        $aiEnabled = (string) $this->configService->get('ai_enabled', '0') === '1';
        if (! $aiEnabled && ! $allowWhenDisabled) {
            throw new RuntimeException('Fitur Gemini AI saat ini sedang dinonaktifkan di halaman Pengaturan.');
        }

        $apiKey = $this->resolveEffectiveApiKey($options['api_key'] ?? null);
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API Key belum dikonfigurasi oleh Manajer.');
        }

        $todayCount = $this->getTodayUsageCount();
        $dailyLimit = $this->getDailySafetyLimit();
        if ($todayCount >= $dailyLimit) {
            $this->triggerQuotaAutoShutoff(
                "Batas pengaman pemakaian harian lokal ({$dailyLimit} request/hari) telah tercapai.",
                $actorUser,
                'LOCAL_DAILY_LIMIT'
            );
        }

        $model = trim((string) ($options['model'] ?? $this->configService->get('gemini_model', self::DEFAULT_MODEL)))
            ?: self::DEFAULT_MODEL;
        $model = str_starts_with($model, 'models/') ? substr($model, 7) : $model;

        $contents = is_string($promptOrContents)
            ? [['parts' => [['text' => $promptOrContents]]]]
            : $promptOrContents;

        $payload = ['contents' => $contents];
        if (! empty($options['generationConfig']) && is_array($options['generationConfig'])) {
            $payload['generationConfig'] = $options['generationConfig'];
        }
        if (! empty($options['systemInstruction']) && is_string($options['systemInstruction'])) {
            $payload['systemInstruction'] = ['parts' => [['text' => $options['systemInstruction']]]];
        }

        $endpoint = self::API_BASE."/models/{$model}:generateContent";
        $startedAt = microtime(true);

        $response = $this->executeGeminiRequest(
            fn () => $this->geminiHttpClient($apiKey)->post($endpoint, $payload),
            $model,
            $apiKey,
            $actorUser,
            countUsageOnComplete: true
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        $json = $response->json();
        $text = (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $usage = is_array($json['usageMetadata'] ?? null) ? $json['usageMetadata'] : [];

        $inputTokens = max(0, (int) ($usage['promptTokenCount'] ?? 0));
        $outputTokens = max(0, (int) ($usage['candidatesTokenCount'] ?? 0));
        $this->recordSuccessfulUsage($model, $inputTokens, $outputTokens);

        return [
            'ok' => true,
            'http_status' => $response->status(),
            'model' => $model,
            'latency_ms' => $latencyMs,
            'text' => $text,
            'usage' => $usage,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'raw' => $json,
        ];
    }

    /**
     * Kompres 1 atau beberapa gambar <= 1 MB ke file sementara, kirim ke Gemini API untuk parsing JSON,
     * lalu hapus seluruh file sementara di blok finally (@unlink).
     *
     * @param  array<int, \Illuminate\Http\UploadedFile|string>  $imageInputs
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function analyzeImagesWithJsonPrompt(array $imageInputs, string $prompt, ?User $actor = null, array $options = []): array
    {
        $tempPaths = [];
        $parts = [['text' => $prompt]];

        try {
            foreach ($imageInputs as $input) {
                $rawBinary = null;

                if ($input instanceof \Illuminate\Http\UploadedFile) {
                    $real = $input->getRealPath();
                    if ($real && is_file($real)) {
                        $rawBinary = @file_get_contents($real) ?: null;
                    }
                } elseif (is_string($input) && str_starts_with(trim($input), 'data:image/')) {
                    $decoded = $this->mediaService->decodeImageDataUrl($input);
                    $rawBinary = $decoded['binary'] ?? null;
                }

                if (! is_string($rawBinary) || $rawBinary === '') {
                    continue;
                }

                // Kompres otomatis agar <= 1 MB (1.048.576 bytes) dan tajam terbaca AI
                $compressed = $this->mediaService->compressImageToMaxBytes($rawBinary, 1048576, 1600);
                $tmpDir = storage_path('app/temp_ai');
                if (! is_dir($tmpDir)) {
                    @mkdir($tmpDir, 0775, true);
                }
                if (! is_dir($tmpDir) || ! is_writable($tmpDir)) {
                    $tmpDir = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR);
                }

                $tmpPath = ($tmpDir !== '' && is_dir($tmpDir) && is_writable($tmpDir))
                    ? $tmpDir.DIRECTORY_SEPARATOR.'kdkmp_ai_'.Str::uuid()->toString().'.jpg'
                    : null;

                if ($tmpPath && @file_put_contents($tmpPath, $compressed) !== false) {
                    $tempPaths[] = $tmpPath;
                    $payloadBytes = @file_get_contents($tmpPath) ?: $compressed;
                } else {
                    $payloadBytes = $compressed;
                }

                $parts[] = [
                    'inlineData' => [
                        'mimeType' => 'image/jpeg',
                        'data' => base64_encode($payloadBytes),
                    ],
                ];
            }

            if (count($parts) <= 1) {
                throw new RuntimeException('Tidak ada file gambar valid yang dapat diproses untuk pemindaian AI.');
            }

            $res = $this->generateContent([['parts' => $parts]], array_merge([
                'actor' => $actor,
                'generationConfig' => [
                    'temperature' => 0.1,
                    'maxOutputTokens' => (int) ($options['maxOutputTokens'] ?? 4096),
                    'responseMimeType' => 'application/json',
                ],
            ], $options));

            $decoded = $this->decodeJsonSafely((string) ($res['text'] ?? ''));
            if (! is_array($decoded)) {
                throw new RuntimeException('Respons AI tidak menghasilkan format JSON yang valid. Silakan ulangi dengan foto yang lebih jelas.');
            }

            return [
                'ok' => true,
                'model' => $res['model'],
                'latency_ms' => $res['latency_ms'],
                'data' => $decoded,
                'raw_text' => $res['text'],
                'usage' => $res['usage'] ?? [],
                'images_processed' => count($parts) - 1,
                'temp_files_cleaned' => count($tempPaths),
            ];
        } finally {
            foreach ($tempPaths as $tmp) {
                $this->deleteTempFile($tmp);
            }
        }
    }

    /**
     * Analisis satu atau beberapa dokumen (PDF maupun gambar) menggunakan Gemini inlineData.
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     * @return array<string, mixed>
     */
    public function analyzeDocumentsWithJsonPrompt(array $files, string $prompt, ?User $actor = null, array $options = []): array
    {
        $tempPaths = [];
        $parts = [['text' => $prompt]];

        try {
            foreach ($files as $file) {
                if (! $file instanceof \Illuminate\Http\UploadedFile) {
                    continue;
                }

                $real = $file->getRealPath();
                if (! $real || ! is_file($real)) {
                    continue;
                }

                $rawBinary = @file_get_contents($real) ?: null;
                if (! is_string($rawBinary) || $rawBinary === '') {
                    continue;
                }

                $ext = strtolower((string) ($file->getClientOriginalExtension() ?: ''));
                $mime = strtolower((string) ($file->getMimeType() ?: ''));
                $isPdf = $ext === 'pdf' || $mime === 'application/pdf';

                if ($isPdf) {
                    if (strlen($rawBinary) > 15 * 1024 * 1024) {
                        throw new RuntimeException('Ukuran file PDF melebihi batas 15 MB untuk pemindaian AI.');
                    }
                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => 'application/pdf',
                            'data' => base64_encode($rawBinary),
                        ],
                    ];
                } else {
                    $compressed = $this->mediaService->compressImageToMaxBytes($rawBinary, 1048576, 1600);
                    $tmpDir = storage_path('app/temp_ai');
                    if (! is_dir($tmpDir)) {
                        @mkdir($tmpDir, 0775, true);
                    }
                    if (! is_dir($tmpDir) || ! is_writable($tmpDir)) {
                        $tmpDir = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR);
                    }
                    $tmpPath = ($tmpDir !== '' && is_dir($tmpDir) && is_writable($tmpDir))
                        ? $tmpDir.DIRECTORY_SEPARATOR.'kdkmp_doc_'.Str::uuid()->toString().'.jpg'
                        : null;

                    if ($tmpPath && @file_put_contents($tmpPath, $compressed) !== false) {
                        $tempPaths[] = $tmpPath;
                        $payloadBytes = @file_get_contents($tmpPath) ?: $compressed;
                    } else {
                        $payloadBytes = $compressed;
                    }

                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => 'image/jpeg',
                            'data' => base64_encode($payloadBytes),
                        ],
                    ];
                }
            }

            if (count($parts) <= 1) {
                throw new RuntimeException('Tidak ada dokumen PDF atau gambar valid yang dapat diproses AI.');
            }

            $res = $this->generateContent([['parts' => $parts]], array_merge([
                'actor' => $actor,
                'generationConfig' => [
                    'temperature' => 0.1,
                    'maxOutputTokens' => (int) ($options['maxOutputTokens'] ?? 4096),
                    'responseMimeType' => 'application/json',
                ],
            ], $options));

            $decoded = $this->decodeJsonSafely((string) ($res['text'] ?? ''));
            if (! is_array($decoded)) {
                throw new RuntimeException('Respons AI tidak menghasilkan format JSON yang valid. Pastikan file jelas dan tidak terpotong.');
            }

            return [
                'ok' => true,
                'model' => $res['model'],
                'latency_ms' => $res['latency_ms'],
                'data' => $decoded,
                'raw_text' => $res['text'],
                'usage' => $res['usage'] ?? [],
                'documents_processed' => count($parts) - 1,
                'temp_files_cleaned' => count($tempPaths),
            ];
        } finally {
            foreach ($tempPaths as $tmp) {
                $this->deleteTempFile($tmp);
            }
        }
    }

    /**
     * Uji coba koneksi Gemini API sekaligus verifikasi pembacaan identitas KDKMP & User Aktif dari DB.
     *
     * @return array<string, mixed>
     */
    public function testConnectionAndContext(User $user, ?string $overrideApiKey = null, ?string $overrideModel = null): array
    {
        $settings = $this->configService->all();

        $kdkmpContext = [
            'nama_kdkmp' => trim((string) ($settings['gerai_name'] ?? '')) ?: 'KDKMP Monitoring',
            'badan_hukum' => trim((string) ($settings['badan_hukum'] ?? '')) ?: '-',
            'desa_kelurahan' => trim((string) ($settings['gerai_kelurahan_nama'] ?? '')) ?: '-',
            'kecamatan' => trim((string) ($settings['gerai_kecamatan_nama'] ?? '')) ?: '-',
            'kabupaten_kota' => trim((string) ($settings['gerai_kabupaten_nama'] ?? '')) ?: '-',
            'provinsi' => trim((string) ($settings['gerai_provinsi_nama'] ?? '')) ?: '-',
        ];

        $userContext = [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username ?: $user->email,
            'email' => $user->email,
            'role_jabatan' => $user->role_jabatan,
        ];

        $prompt = "Anda adalah asisten diagnostik sistem KDKMP Monitoring.\n"
            ."Konfirmasikan bahwa Anda dapat membaca data JSON database berikut dengan tepat dan kembalikan HANYA JSON valid dengan kunci: "
            ."{\"status\":\"OK\",\"kdkmp_name\":\"...\",\"kdkmp_region\":\"...\",\"user_name\":\"...\",\"user_role\":\"...\",\"confirmation_note\":\"...\"}.\n\n"
            .'Data Database KDKMP & User Aktif: '.json_encode([
                'kdkmp' => $kdkmpContext,
                'active_user' => $userContext,
            ], JSON_UNESCAPED_UNICODE);

        $result = $this->generateContent($prompt, [
            'allow_when_disabled' => true,
            'api_key' => $overrideApiKey,
            'model' => $overrideModel,
            'actor' => $user,
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 512,
                'responseMimeType' => 'application/json',
            ],
        ]);

        $rawText = trim((string) ($result['text'] ?? ''));
        $decoded = $this->decodeJsonSafely($rawText);

        ActivityLogger::log(
            'EDIT_MASTER',
            'Pengaturan',
            "Uji coba koneksi Gemini AI ({$result['model']}, HTTP {$result['http_status']}, {$result['latency_ms']} ms) berhasil",
            $user
        );

        return [
            'ok' => true,
            'http_status' => $result['http_status'],
            'model' => $result['model'],
            'latency_ms' => $result['latency_ms'],
            'kdkmp_context' => $kdkmpContext,
            'user_context' => $userContext,
            'ai_confirmation' => $decoded,
            'raw_text' => $rawText,
            'usage' => $result['usage'] ?? [],
            'status_payload' => $this->getStatusPayload(),
        ];
    }

    /**
     * Eksekusi pemutus otomatis saat kuota harian habis + simpan jadwal reset + kirim Telegram Manajer.
     */
    public function triggerQuotaAutoShutoff(string $reasonDetail, ?User $actor = null, string $reasonCode = 'RESOURCE_EXHAUSTED'): never
    {
        $nextReset = $this->calculateNextQuotaResetAt();
        $remainingHhMm = $this->formatRemainingHhMm($nextReset);
        $resetTimeWib = $nextReset->format('H.i').' WIB ('.$nextReset->format('d/m/Y').')';

        $this->configService->setMany([
            'ai_enabled' => '0',
            'ai_quota_exhausted_until' => $nextReset->toIso8601String(),
        ], 'ai');

        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP Monitoring'));

        ActivityLogger::log(
            'EDIT_MASTER',
            'Pengaturan',
            "Auto-Shutoff Gemini AI aktif karena kuota habis ({$reasonCode}). Reset pada {$resetTimeWib}.",
            $actor
        );

        $tgMsg = "⚠️ <b>PERINGATAN KUOTA AI HABIS — AUTO SHUTOFF</b>\n"
            ."Gerai: <b>".e($geraiName)."</b>\n"
            ."Status: Seluruh fitur Gemini AI <b>dimatikan otomatis</b> untuk mencegah error berulang atau biaya tambahan.\n"
            ."Alasan: ".e($reasonDetail)."\n"
            ."Estimasi Reset Kuota: <b>".e($resetTimeWib)."</b> (sisa ± <code>{$remainingHhMm}</code>)\n"
            .'Operasional koperasi tetap berjalan normal dalam mode input manual.';

        $this->mediaService->sendTelegramText($tgMsg);

        throw new GeminiQuotaExhaustedException(
            'Batas pemakaian gratis Gemini API hari ini telah tercapai. Fitur AI dimatikan otomatis hingga '.$resetTimeWib.'.',
            $nextReset,
            $remainingHhMm,
            $resetTimeWib,
            $reasonCode
        );
    }

    private function resolveEffectiveApiKey(?string $overrideApiKey): string
    {
        $candidate = trim((string) $overrideApiKey);
        if ($candidate !== '' && ! $this->isMaskedPlaceholder($candidate)) {
            return $candidate;
        }

        return $this->getDecryptedApiKey();
    }

    private function geminiHttpClient(string $apiKey): PendingRequest
    {
        return Http::withHeaders([
            'x-goog-api-key' => $apiKey,
        ])
            ->withOptions([
                'curl' => [
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                ],
            ])
            ->connectTimeout(15)
            ->timeout(60)
            ->acceptJson();
    }

    /**
     * Eksekusi panggilan HTTP Gemini API dengan retry 1x untuk 500/503 dan penanganan error terstruktur.
     *
     * @param  callable(): Response  $sender
     */
    private function executeGeminiRequest(
        callable $sender,
        string $modelLabel,
        string $apiKey,
        ?User $actor = null,
        bool $countUsageOnComplete = false
    ): Response {
        $maxAttempts = 2; // 1 panggilan utama + maks 1x retry pada HTTP 500/503
        $response = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $sender();
            } catch (ConnectionException $e) {
                $safeMsg = $this->sanitizeErrorMessage($e->getMessage(), $apiKey);
                $this->safeLogWarning('Gemini AI network/timeout error', [
                    'model' => $modelLabel,
                    'attempt' => $attempt,
                    'error' => $safeMsg,
                ]);

                throw new RuntimeException(
                    'Koneksi ke server Google AI habis waktu (timeout). Periksa koneksi internet gerai lalu coba lagi, atau lanjutkan input manual.'
                );
            } catch (Throwable $e) {
                $safeMsg = $this->sanitizeErrorMessage($e->getMessage(), $apiKey);
                $this->safeLogWarning('Gemini AI transport error', [
                    'model' => $modelLabel,
                    'attempt' => $attempt,
                    'error' => $safeMsg,
                ]);

                if ($this->looksLikeTimeoutMessage($safeMsg)) {
                    throw new RuntimeException(
                        'Koneksi ke server Google AI habis waktu (timeout). Periksa koneksi internet gerai lalu coba lagi, atau lanjutkan input manual.'
                    );
                }

                throw new RuntimeException(
                    'Koneksi ke server Google AI gagal. Periksa koneksi internet gerai lalu coba lagi, atau lanjutkan input manual. Detail: '.$safeMsg
                );
            }

            if (in_array($response->status(), [500, 503], true) && $attempt < $maxAttempts) {
                $safeBody = $this->sanitizeErrorMessage((string) ($response->json('error.message') ?? $response->body()), $apiKey);
                $this->safeLogWarning('Gemini AI temporary server error, retrying once', [
                    'model' => $modelLabel,
                    'status' => $response->status(),
                    'error' => $safeBody,
                ]);

                if (! app()->runningUnitTests()) {
                    usleep(2000000);
                }

                continue;
            }

            break;
        }

        if (! $response instanceof Response) {
            throw new RuntimeException('Koneksi ke server Google AI gagal memproses permintaan.');
        }

        if ($countUsageOnComplete) {
            $this->incrementDailyCounter();
        }

        if ($this->isQuotaExceededResponse($response)) {
            $rawApiMsg = (string) ($response->json('error.message') ?? 'Quota exceeded / HTTP 429');
            $safeApiMsg = $this->sanitizeErrorMessage($rawApiMsg, $apiKey);
            $this->safeLogWarning('Gemini AI quota exhausted (HTTP 429)', [
                'model' => $modelLabel,
                'status' => $response->status(),
                'error' => $safeApiMsg,
            ]);

            $this->triggerQuotaAutoShutoff(
                "Kuota harian Gemini API habis (HTTP {$response->status()}: {$safeApiMsg}).",
                $actor,
                'RESOURCE_EXHAUSTED'
            );
        }

        if (! $response->successful()) {
            $status = $response->status();
            $rawApiMsg = (string) ($response->json('error.message') ?? $response->body());
            $safeApiMsg = $this->sanitizeErrorMessage($rawApiMsg, $apiKey);

            $this->safeLogWarning('Gemini AI HTTP error', [
                'model' => $modelLabel,
                'status' => $status,
                'error' => $safeApiMsg,
            ]);

            if ($status === 404) {
                throw new RuntimeException(
                    "Model AI ({$modelLabel}) tidak ditemukan atau tidak didukung. Silakan pilih model lain melalui tombol Muat Daftar Model Resmi di menu Pengaturan."
                );
            }

            if (in_array($status, [400, 403], true)) {
                $detail = $safeApiMsg !== '' ? ' (Detail: '.Str::limit($safeApiMsg, 140).')' : '';
                throw new RuntimeException(
                    "API Key Gemini tidak valid atau ditolak oleh Google AI Studio (HTTP {$status}). Silakan periksa API Key di menu Pengaturan.{$detail}"
                );
            }

            if (in_array($status, [500, 503], true)) {
                throw new RuntimeException(
                    "Server Google AI sedang sibuk sementara (HTTP {$status}). Silakan coba beberapa saat lagi atau lanjutkan input manual."
                );
            }

            throw new RuntimeException("Gemini API mengembalikan error HTTP {$status}: ".Str::limit($safeApiMsg, 180));
        }

        return $response;
    }

    /**
     * Catat log peringatan secara aman tanpa memicu error jika file laravel.log tidak writable di hosting.
     *
     * @param  array<string, mixed>  $context
     */
    private function safeLogWarning(string $message, array $context = []): void
    {
        try {
            Log::warning($message, $context);
        } catch (Throwable) {
            // Abaikan error tulis log agar alur API & Auto-Shutoff tetap berjalan mulus.
        }
    }

    private function looksLikeTimeoutMessage(string $message): bool
    {
        $lower = strtolower($message);

        return str_contains($lower, 'timed out')
            || str_contains($lower, 'timeout')
            || str_contains($lower, 'curl error 28');
    }

    private function incrementDailyCounter(): void
    {
        $cycleDate = $this->getCurrentCycleDate();
        $count = $this->getTodayUsageCount() + 1;

        $this->configService->setMany([
            'ai_daily_request_date' => $cycleDate,
            'ai_daily_request_count' => (string) $count,
        ], 'ai');
    }

    private function recordSuccessfulUsage(string $model, int $inputTokens, int $outputTokens): void
    {
        $cycleDate = $this->getCurrentCycleDate();
        $logs = $this->readRawUsageLogs();

        if (! isset($logs[$cycleDate]) || ! is_array($logs[$cycleDate])) {
            $logs[$cycleDate] = [];
        }

        $current = $logs[$cycleDate][$model] ?? [
            'requests' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
        ];

        $logs[$cycleDate][$model] = [
            'requests' => max(0, (int) ($current['requests'] ?? 0)) + 1,
            'input_tokens' => max(0, (int) ($current['input_tokens'] ?? 0)) + max(0, $inputTokens),
            'output_tokens' => max(0, (int) ($current['output_tokens'] ?? 0)) + max(0, $outputTokens),
        ];

        $logs = $this->pruneUsageLogs28Days($logs);

        $this->configService->setMany([
            'ai_usage_logs' => json_encode($logs, JSON_UNESCAPED_UNICODE) ?: '{}',
        ], 'ai');
    }

    /**
     * Ambil ringkasan statistik siklus hari ini (reset 15.00 WIB / 00.00 America/Los_Angeles) dan kumulatif 28 hari.
     *
     * @return array<string, mixed>
     */
    public function getUsageStatistics(): array
    {
        $cycleDate = $this->getCurrentCycleDate();
        $nextReset = $this->calculateNextQuotaResetAt();
        $logs = $this->pruneUsageLogs28Days($this->readRawUsageLogs());

        $todayRequests = 0;
        $todayInput = 0;
        $todayOutput = 0;
        $todayByModel = [];

        foreach (($logs[$cycleDate] ?? []) as $model => $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $req = max(0, (int) ($entry['requests'] ?? 0));
            $in = max(0, (int) ($entry['input_tokens'] ?? 0));
            $out = max(0, (int) ($entry['output_tokens'] ?? 0));

            $todayRequests += $req;
            $todayInput += $in;
            $todayOutput += $out;
            $todayByModel[] = [
                'model' => (string) $model,
                'requests' => $req,
                'input_tokens' => $in,
                'output_tokens' => $out,
                'total_tokens' => $in + $out,
            ];
        }

        usort($todayByModel, fn ($a, $b) => $b['requests'] <=> $a['requests']);

        $cumRequests = 0;
        $cumInput = 0;
        $cumOutput = 0;
        $cumMap = [];

        foreach ($logs as $dateKey => $modelsMap) {
            if (! is_array($modelsMap)) {
                continue;
            }
            foreach ($modelsMap as $model => $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $modelName = (string) $model;
                $req = max(0, (int) ($entry['requests'] ?? 0));
                $in = max(0, (int) ($entry['input_tokens'] ?? 0));
                $out = max(0, (int) ($entry['output_tokens'] ?? 0));

                $cumRequests += $req;
                $cumInput += $in;
                $cumOutput += $out;

                if (! isset($cumMap[$modelName])) {
                    $cumMap[$modelName] = [
                        'model' => $modelName,
                        'requests' => 0,
                        'input_tokens' => 0,
                        'output_tokens' => 0,
                        'total_tokens' => 0,
                        'last_used_date' => (string) $dateKey,
                    ];
                }

                $cumMap[$modelName]['requests'] += $req;
                $cumMap[$modelName]['input_tokens'] += $in;
                $cumMap[$modelName]['output_tokens'] += $out;
                $cumMap[$modelName]['total_tokens'] += ($in + $out);
                if ((string) $dateKey > $cumMap[$modelName]['last_used_date']) {
                    $cumMap[$modelName]['last_used_date'] = (string) $dateKey;
                }
            }
        }

        $cumByModel = array_values($cumMap);
        usort($cumByModel, fn ($a, $b) => $b['requests'] <=> $a['requests']);

        return [
            'cycle_date' => $cycleDate,
            'next_reset_wib' => $nextReset->format('H.i').' WIB ('.$nextReset->format('d/m/Y').')',
            'today' => [
                'date' => $cycleDate,
                'requests' => $todayRequests,
                'input_tokens' => $todayInput,
                'output_tokens' => $todayOutput,
                'total_tokens' => $todayInput + $todayOutput,
                'by_model' => $todayByModel,
            ],
            'cumulative_28d' => [
                'days' => 28,
                'requests' => $cumRequests,
                'input_tokens' => $cumInput,
                'output_tokens' => $cumOutput,
                'total_tokens' => $cumInput + $cumOutput,
                'by_model' => $cumByModel,
            ],
        ];
    }

    /**
     * @return array<string, array<string, array<string, int>>>
     */
    private function readRawUsageLogs(): array
    {
        $raw = (string) $this->configService->get('ai_usage_logs', '{}');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $logs
     * @return array<string, array<string, array<string, int>>>
     */
    private function pruneUsageLogs28Days(array $logs): array
    {
        $cutoffDate = Carbon::now('America/Los_Angeles')->subDays(27)->toDateString();
        $pruned = [];

        foreach ($logs as $dateKey => $modelsMap) {
            if (! is_string($dateKey) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateKey)) {
                continue;
            }
            if ($dateKey < $cutoffDate || ! is_array($modelsMap)) {
                continue;
            }
            $pruned[$dateKey] = $modelsMap;
        }

        ksort($pruned);

        return $pruned;
    }

    private function isQuotaExceededResponse(Response $response): bool
    {
        if ($response->status() === 429) {
            return true;
        }

        $statusStr = strtoupper((string) ($response->json('error.status') ?? ''));
        if (str_contains($statusStr, 'RESOURCE_EXHAUSTED')) {
            return true;
        }

        $msg = strtolower((string) ($response->json('error.message') ?? $response->body()));

        return str_contains($msg, 'resource_exhausted')
            || str_contains($msg, 'quota exceeded')
            || str_contains($msg, 'exceeded your current quota')
            || str_contains($msg, 'rate limit');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonSafely(string $rawText): ?array
    {
        if ($rawText === '') {
            return null;
        }

        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $rawText) ?? $rawText;
        $decoded = json_decode(trim($clean), true);

        return is_array($decoded) ? $decoded : null;
    }
}
