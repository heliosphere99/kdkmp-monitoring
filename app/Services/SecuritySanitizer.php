<?php

namespace App\Services;

use Throwable;

class SecuritySanitizer
{
    /**
     * Mask sensitive tokens, API keys, passwords, raw SQL errors, and server paths from strings.
     */
    public static function maskSensitive(?string $text, array $extraSecrets = []): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $sanitized = $text;

        foreach ($extraSecrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $sanitized = str_replace($secret, '***HIDDEN***', $sanitized);
            }
        }

        // Mask environment & config secrets if currently loaded in memory
        $runtimeSecrets = array_filter([
            config('app.key'),
            config('database.connections.mysql.password'),
            config('mail.mailers.smtp.password'),
            env('DB_PASSWORD'),
            env('MAIL_PASSWORD'),
            env('TELEGRAM_BOT_TOKEN'),
            env('GEMINI_API_KEY'),
        ], fn ($val) => is_string($val) && strlen($val) >= 4);

        foreach ($runtimeSecrets as $secret) {
            $sanitized = str_replace($secret, '***HIDDEN***', $sanitized);
        }

        $patterns = [
            // Google Gemini / Google Cloud API keys
            '/AIza[0-9A-Za-z\-_]{6,}/' => '***HIDDEN***',
            // Telegram Bot API tokens (termasuk pola /bot12345678:ABCdef... di URL)
            '/(?:bot)?\d{7,12}:[0-9A-Za-z\-_]{25,}/i' => '***HIDDEN***',
            // Query parameters carrying keys or tokens
            '/([?&](?:key|api_key|token|access_token|bot_token|secret|password)=)[^&\s"\']+/i' => '$1***HIDDEN***',
            // HTTP Authorization Bearer tokens & header tokens
            '/(Authorization\s*[:=]\s*Bearer\s+)[A-Za-z0-9\-._~+\/=]+/i' => '$1***HIDDEN***',
            '/(x-goog-api-key\s*[:=]\s*)[A-Za-z0-9\-._~+\/=]+/i' => '$1***HIDDEN***',
            // Raw SQL / DSN / connection errors
            '/SQLSTATE\[[A-Z0-9]+\]:?[^(\r\n]*/i' => 'Terjadi gangguan akses database.',
            '/\(Connection:\s*[^)]+\)/i' => '',
            '/\(SQL:\s*[^)]+\)/i' => '',
            // Common filesystem absolute paths (macOS / Linux / cPanel / Windows XAMPP)
            '/(?:\/Applications|\/Users|\/home|\/var\/www|\/srv|\/opt)\/[^\s"\')]+/i' => '[server-path]',
            '/[A-Za-z]:\\\\[^\s"\')]+/i' => '[server-path]',
        ];

        $sanitized = (string) preg_replace(array_keys($patterns), array_values($patterns), $sanitized);

        return trim(preg_replace('/\s{2,}/', ' ', $sanitized) ?? $sanitized);
    }

    /**
     * Format a saved secret for display in an input placeholder without leaking raw value.
     */
    public static function maskForInput(?string $secret): string
    {
        if (! is_string($secret) || trim($secret) === '') {
            return '';
        }

        $trimmed = trim($secret);
        $len = strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('•', 8);
        }

        return '••••••••'.substr($trimmed, -4);
    }

    /**
     * Detect if a submitted form value is empty or just a masked placeholder.
     */
    public static function isMaskedPlaceholder(?string $value): bool
    {
        if (! is_string($value)) {
            return true;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return true;
        }

        return str_contains($trimmed, '••••') || str_starts_with($trimmed, '****');
    }

    /**
     * Convert an exception into a safe, user-friendly Indonesian message without leaking credentials/SQL/paths.
     */
    public static function friendlyError(Throwable $e, string $fallback = 'Terjadi kesalahan pada server. Silakan coba beberapa saat lagi.', array $extraSecrets = []): string
    {
        $raw = $e->getMessage();

        if (stripos($raw, 'SQLSTATE') !== false || stripos($raw, '(Connection:') !== false) {
            return $fallback;
        }

        $masked = self::maskSensitive($raw, $extraSecrets);
        if ($masked === '' || str_contains($masked, 'Terjadi gangguan akses database.')) {
            return $fallback;
        }

        // If message looks heavily redacted or overly technical, prefer clean fallback
        if (str_contains($masked, '[server-path]') || strlen($masked) > 220) {
            return $fallback;
        }

        return $masked;
    }
}
