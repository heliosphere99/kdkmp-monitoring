<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileService
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const FAILURE_COUNTER_KEY = 'turnstile_consecutive_failures';

    public const TEST_SECRET_PASS = '1x0000000000000000000000000000000AA';

    public function __construct(private readonly DynamicConfigService $configService) {}

    public function isEnabledSetting(): bool
    {
        return (string) $this->configService->get('turnstile_enabled', '0') === '1';
    }

    public function getSiteKey(): string
    {
        $fromDb = trim((string) $this->configService->get('turnstile_site_key', ''));
        if ($fromDb !== '') {
            return $fromDb;
        }

        return trim((string) env('TURNSTILE_SITE_KEY', ''));
    }

    /**
     * @return array{value: string, source: string, decrypt_error: bool}
     */
    public function getSecretKeyInfo(): array
    {
        $rawDb = trim((string) $this->configService->get('turnstile_secret_key', ''));
        if ($rawDb !== '') {
            try {
                $decrypted = trim(Crypt::decryptString($rawDb));

                return [
                    'value' => $decrypted,
                    'source' => 'db',
                    'decrypt_error' => false,
                ];
            } catch (Throwable) {
                Log::warning('Turnstile: gagal mendekripsi turnstile_secret_key dari database. Periksa APP_KEY atau simpan ulang Secret Key di /pengaturan?tab=keamanan.');

                return [
                    'value' => '',
                    'source' => 'db',
                    'decrypt_error' => true,
                ];
            }
        }

        $fromEnv = trim((string) env('TURNSTILE_SECRET_KEY', ''));
        if ($fromEnv !== '') {
            return [
                'value' => $fromEnv,
                'source' => 'env',
                'decrypt_error' => false,
            ];
        }

        return [
            'value' => '',
            'source' => 'none',
            'decrypt_error' => false,
        ];
    }

    public function getDecryptedSecretKey(): string
    {
        return $this->getSecretKeyInfo()['value'];
    }

    public function hasDecryptError(): bool
    {
        return $this->getSecretKeyInfo()['decrypt_error'];
    }

    public function getTheme(): string
    {
        $theme = strtolower(trim((string) $this->configService->get('turnstile_theme', 'auto')));

        return in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto';
    }

    /**
     * Aktif hanya bila turnstile_enabled = '1' DAN Site Key + Secret Key valid terisi.
     * Jika key kosong -> auto-bypass (false) agar admin tidak terkunci.
     */
    public function isActive(): bool
    {
        if (! $this->isEnabledSetting()) {
            return false;
        }

        $secretInfo = $this->getSecretKeyInfo();
        if ($secretInfo['decrypt_error']) {
            return false;
        }

        return $this->getSiteKey() !== '' && $secretInfo['value'] !== '';
    }

    public function saveSecretKey(string $plainSecret): void
    {
        $clean = trim($plainSecret);
        if ($clean === '') {
            $this->configService->set('turnstile_secret_key', '', 'encrypted', 'security');

            return;
        }

        $this->configService->set('turnstile_secret_key', Crypt::encryptString($clean), 'encrypted', 'security');
    }

    /**
     * @return array{enabled: bool, max_user: int, max_ip: int, decay_minutes: int}
     */
    public function rateLimitConfig(): array
    {
        $enabled = (string) $this->configService->get('login_rate_limit_enabled', '1') === '1';
        $maxUser = max(3, min(50, (int) $this->configService->get('login_max_attempts_user', 5)));
        $maxIp = max(5, min(100, (int) $this->configService->get('login_max_attempts_ip', 20)));
        $decay = max(1, min(60, (int) $this->configService->get('login_decay_minutes', 1)));

        return [
            'enabled' => $enabled,
            'max_user' => $maxUser,
            'max_ip' => $maxIp,
            'decay_minutes' => $decay,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statusSummary(): array
    {
        $secretInfo = $this->getSecretKeyInfo();
        $siteKey = $this->getSiteKey();
        $enabled = $this->isEnabledSetting();

        return [
            'enabled' => $enabled,
            'is_active' => $this->isActive(),
            'site_key' => $siteKey,
            'has_site_key' => $siteKey !== '',
            'has_secret_key' => $secretInfo['value'] !== '',
            'secret_source' => $secretInfo['source'],
            'decrypt_error' => $secretInfo['decrypt_error'],
            'theme' => $this->getTheme(),
            'rate_limit' => $this->rateLimitConfig(),
            'consecutive_failures' => (int) Cache::get(self::FAILURE_COUNTER_KEY, 0),
        ];
    }

    /**
     * Verifikasi token Turnstile secara ketat (success, action cocok, hostname cocok).
     * Fail-closed saat timeout atau gangguan koneksi keluar ke Cloudflare.
     *
     * @return array{ok: bool, message: string, error_type: string, error_codes?: array<int, string>}
     */
    public function verifyToken(string $token, string $remoteIp, string $expectedHost, string $expectedAction = 'login'): array
    {
        $token = trim($token);
        if ($token === '') {
            $this->recordFailure('empty_token', $remoteIp);

            return [
                'ok' => false,
                'message' => 'Verifikasi keamanan anti-bot wajib diselesaikan sebelum masuk.',
                'error_type' => 'missing_token',
            ];
        }

        $secretInfo = $this->getSecretKeyInfo();
        if ($secretInfo['decrypt_error']) {
            return [
                'ok' => false,
                'message' => 'Kunci rahasia Cloudflare Turnstile tidak dapat didekripsi. Hubungi administrator.',
                'error_type' => 'decrypt_error',
            ];
        }

        $secret = $secretInfo['value'];
        if ($secret === '') {
            return ['ok' => true, 'message' => 'Auto-bypass (secret key kosong).', 'error_type' => 'none'];
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
                ->post(self::VERIFY_URL, [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $remoteIp,
                ]);
            $isHttpOk = $response->successful();
            $httpStatus = $response->status();
            $data = $isHttpOk ? $response->json() : null;
        } catch (ConnectionException $e) {
            $this->recordFailure('timeout', $remoteIp, $e->getMessage());

            return [
                'ok' => false,
                'message' => 'Koneksi server ke layanan verifikasi Cloudflare Turnstile sedang terputus atau timeout. Silakan coba lagi beberapa saat, atau administrator dapat menonaktifkan sementara melalui Pengaturan / DB.',
                'error_type' => 'timeout',
            ];
        } catch (Throwable $e) {
            $this->recordFailure('network_error', $remoteIp, $e->getMessage());

            return [
                'ok' => false,
                'message' => 'Layanan verifikasi Cloudflare Turnstile tidak dapat dijangkau sementara. Silakan coba lagi beberapa saat.',
                'error_type' => 'network_error',
            ];
        }

        if (! $isHttpOk) {
            $this->recordFailure('http_'.$httpStatus, $remoteIp);

            return [
                'ok' => false,
                'message' => 'Server Cloudflare Turnstile mengembalikan respons tidak normal (HTTP '.$httpStatus.'). Silakan coba lagi.',
                'error_type' => 'http_error',
            ];
        }

        if (! is_array($data) || ($data['success'] ?? false) !== true) {
            $codes = is_array($data['error-codes'] ?? null) ? array_values($data['error-codes']) : [];
            $this->recordFailure('verify_failed', $remoteIp, implode(',', $codes));

            return [
                'ok' => false,
                'message' => 'Verifikasi keamanan anti-bot gagal atau token sudah kedaluwarsa. Silakan centang ulang dan coba masuk kembali.',
                'error_type' => 'invalid_token',
                'error_codes' => $codes,
            ];
        }

        $returnedAction = (string) ($data['action'] ?? '');
        if ($returnedAction !== $expectedAction) {
            $this->recordFailure('action_mismatch', $remoteIp, "expected={$expectedAction},got={$returnedAction}");

            return [
                'ok' => false,
                'message' => $expectedAction === 'login'
                    ? 'Token verifikasi keamanan tidak sesuai untuk halaman login.'
                    : 'Token verifikasi keamanan tidak sesuai untuk halaman ini.',
                'error_type' => 'action_mismatch',
            ];
        }

        $returnedHost = strtolower(trim((string) ($data['hostname'] ?? '')));
        $cleanExpectedHost = strtolower(trim($expectedHost));
        $hostOk = $returnedHost !== '' && $returnedHost === $cleanExpectedHost;

        // Di environment lokal, izinkan hostname example.com khusus jika memakai dummy test key Cloudflare
        if (! $hostOk && app()->environment('local') && $secret === self::TEST_SECRET_PASS && $returnedHost === 'example.com') {
            $hostOk = true;
        }

        if (! $hostOk) {
            $this->recordFailure('hostname_mismatch', $remoteIp, "expected={$cleanExpectedHost},got={$returnedHost}");

            return [
                'ok' => false,
                'message' => 'Token verifikasi keamanan tidak berasal dari domain aplikasi ini.',
                'error_type' => 'hostname_mismatch',
            ];
        }

        Cache::forget(self::FAILURE_COUNTER_KEY);

        return [
            'ok' => true,
            'message' => 'Verifikasi Turnstile berhasil.',
            'error_type' => 'none',
        ];
    }

    /**
     * Uji koneksi ke endpoint siteverify dengan token dummy tanpa membocorkan Secret Key.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public function testConnection(?string $overrideSecret = null): array
    {
        $secret = trim((string) $overrideSecret);
        if ($secret === '' || SecuritySanitizer::isMaskedPlaceholder($secret)) {
            $secretInfo = $this->getSecretKeyInfo();
            if ($secretInfo['decrypt_error']) {
                return [
                    'ok' => false,
                    'status' => 'decrypt_error',
                    'message' => 'Secret Key di database gagal didekripsi. Masukkan ulang Secret Key lalu simpan.',
                ];
            }
            $secret = $secretInfo['value'];
        }

        if ($secret === '') {
            return [
                'ok' => false,
                'status' => 'missing_secret',
                'message' => 'Secret Key belum diisi. Masukkan Secret Key terlebih dahulu sebelum Tes Koneksi.',
            ];
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
                ->post(self::VERIFY_URL, [
                    'secret' => $secret,
                    'response' => 'dummy-connection-test-token',
                ]);
            $isHttpOk = $response->successful();
            $httpStatus = $response->status();
            $data = $isHttpOk ? $response->json() : null;
        } catch (ConnectionException) {
            Log::warning('Turnstile testConnection timeout saat menghubungi Cloudflare siteverify.');

            return [
                'ok' => false,
                'status' => 'timeout',
                'message' => 'Koneksi keluar server ke Cloudflare Turnstile habis waktu (timeout). Periksa internet/firewall hosting.',
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'status' => 'network_error',
                'message' => 'Gagal menghubungi server Cloudflare Turnstile. Periksa koneksi jaringan server.',
            ];
        }

        if (! $isHttpOk) {
            return [
                'ok' => false,
                'status' => 'http_error',
                'message' => 'Cloudflare mengembalikan HTTP '.$httpStatus.'.',
            ];
        }

        $codes = is_array($data['error-codes'] ?? null) ? $data['error-codes'] : [];

        if (in_array('invalid-input-secret', $codes, true) || in_array('missing-input-secret', $codes, true)) {
            return [
                'ok' => false,
                'status' => 'invalid_secret',
                'message' => 'Endpoint Cloudflare terhubung, tetapi Secret Key tidak valid (invalid-input-secret).',
            ];
        }

        // Token dummy memang akan mengembalikan invalid-input-response (atau success:true untuk dummy pass key)
        if (($data['success'] ?? false) === true || in_array('invalid-input-response', $codes, true)) {
            return [
                'ok' => true,
                'status' => 'ok',
                'message' => 'Koneksi ke Cloudflare Turnstile berhasil dan Secret Key diterima oleh server Cloudflare.',
            ];
        }

        return [
            'ok' => false,
            'status' => 'unknown',
            'message' => 'Cloudflare merespons kode: '.($codes !== [] ? implode(', ', $codes) : 'tidak diketahui').'.',
        ];
    }

    private function recordFailure(string $reason, string $ip, string $detail = ''): void
    {
        $count = (int) Cache::get(self::FAILURE_COUNTER_KEY, 0) + 1;
        Cache::put(self::FAILURE_COUNTER_KEY, $count, now()->addMinutes(30));

        if ($reason === 'timeout' || $reason === 'network_error' || $count >= 3) {
            Log::warning('Turnstile verification failure', [
                'reason' => $reason,
                'ip' => $ip,
                'consecutive_failures' => $count,
                'detail' => mb_substr($detail, 0, 120),
            ]);
        }
    }
}
