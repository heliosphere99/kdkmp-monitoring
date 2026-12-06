<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class SecurityCryptoService
{
    private function deriveKey(): string
    {
        $rawKey = (string) config('app.key', 'kdkmp-default-fallback-key');
        if (str_starts_with($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded !== false) {
                $rawKey = $decoded;
            }
        }

        return hash('sha256', $rawKey, true);
    }

    public function encrypt(?string $plain): ?string
    {
        $plain = trim((string) $plain);
        if ($plain === '') {
            return null;
        }

        $key = $this->deriveKey();
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            return null;
        }

        return base64_encode($iv.$ciphertext);
    }

    public function decrypt(?string $payload): ?string
    {
        if (! $payload) {
            return null;
        }

        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) <= 16) {
            return null;
        }

        $iv = substr($raw, 0, 16);
        $ciphertext = substr($raw, 16);
        $plain = openssl_decrypt($ciphertext, 'AES-256-CBC', $this->deriveKey(), OPENSSL_RAW_DATA, $iv);

        return $plain === false ? null : $plain;
    }

    public function hash(?string $plain): ?string
    {
        $plain = trim((string) $plain);
        if ($plain === '') {
            return null;
        }

        return hash('sha256', $plain);
    }

    public function mask(?string $plain): ?string
    {
        $plain = preg_replace('/\s+/', '', (string) $plain);
        if ($plain === '') {
            return null;
        }

        $len = strlen($plain);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        if ($len >= 12) {
            return substr($plain, 0, 6).str_repeat('*', $len - 10).substr($plain, -4);
        }

        return substr($plain, 0, 3).str_repeat('*', $len - 6).substr($plain, -3);
    }

    public function logReveal(User $user, string $targetType, string|int $targetId, string $field, ?Request $request = null): void
    {
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'reveal_sensitive_data',
            'target_type' => $targetType,
            'target_id' => (string) $targetId,
            'description' => "Manajer {$user->name} membuka data terenkripsi ({$field}) pada {$targetType} #{$targetId}.",
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
