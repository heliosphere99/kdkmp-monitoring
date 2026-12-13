<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class NetworkAuditService
{
    /**
     * Resolve the real client IP address, respecting Cloudflare & reverse proxy headers.
     */
    public function resolveClientIp(?Request $request = null): string
    {
        $request ??= request();

        $headers = [
            'CF-Connecting-IP',
            'True-Client-IP',
            'X-Forwarded-For',
            'X-Real-IP',
        ];

        foreach ($headers as $header) {
            $raw = $request->header($header);
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }

            foreach (explode(',', $raw) as $candidate) {
                $ip = trim($candidate);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return (string) ($request->ip() ?: '127.0.0.1');
    }

    /**
     * Lookup ISP name and connection type for a given IP address (cached 24 hours).
     *
     * @return array{isp_name: string, connection_type: string, city: string|null}
     */
    public function lookupIpInfo(?string $ip): array
    {
        $ip = trim((string) $ip);

        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return [
                'isp_name' => 'Tidak Terdeteksi / Offline',
                'connection_type' => 'Lokal',
                'city' => null,
            ];
        }

        $isPublic = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;

        if (!$isPublic) {
            return [
                'isp_name' => 'Localhost / Jaringan Lokal',
                'connection_type' => 'Lokal',
                'city' => null,
            ];
        }

        return Cache::remember("ip_isp_{$ip}", now()->addHours(24), function () use ($ip) {
            try {
                $response = Http::timeout(2)
                    ->connectTimeout(2)
                    ->acceptJson()
                    ->get("http://ip-api.com/json/{$ip}", [
                        'fields' => 'status,isp,org,as,city,mobile',
                    ]);

                if (!$response->ok()) {
                    return [
                        'isp_name' => 'Tidak Terdeteksi / Offline',
                        'connection_type' => 'Broadband Wi-Fi',
                        'city' => null,
                    ];
                }

                $data = $response->json();
                if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
                    return [
                        'isp_name' => 'Tidak Terdeteksi / Offline',
                        'connection_type' => 'Broadband Wi-Fi',
                        'city' => null,
                    ];
                }

                $rawIsp = trim((string) ($data['isp'] ?? $data['org'] ?? ''));
                $city = trim((string) ($data['city'] ?? ''));
                $isMobile = (bool) ($data['mobile'] ?? false);

                [$friendlyIsp, $connectionType] = $this->mapIndonesianIsp($rawIsp, $isMobile);

                if ($city !== '') {
                    $friendlyIsp .= " — {$city}";
                }

                return [
                    'isp_name' => $friendlyIsp,
                    'connection_type' => $connectionType,
                    'city' => $city !== '' ? $city : null,
                ];
            } catch (\Throwable) {
                return [
                    'isp_name' => 'Tidak Terdeteksi / Offline',
                    'connection_type' => 'Broadband Wi-Fi',
                    'city' => null,
                ];
            }
        });
    }

    /**
     * Map raw ASN/ISP strings to clean Indonesian provider names and connection classification.
     *
     * @return array{0: string, 1: string}
     */
    public function mapIndonesianIsp(string $rawIsp, bool $isMobileFlag = false): array
    {
        $lower = mb_strtolower($rawIsp);

        $mobileProviders = [
            'telekomunikasi selular' => 'Telkomsel (Seluler)',
            'telkomsel' => 'Telkomsel (Seluler)',
            'xl axiata' => 'XL Axiata / Axis (Seluler)',
            'axis' => 'XL Axiata / Axis (Seluler)',
            'indosat' => 'Indosat Ooredoo Hutchison (Seluler)',
            'hutchison' => 'Indosat Ooredoo Hutchison (Seluler)',
            'tri indonesia' => 'Indosat Ooredoo Hutchison (Seluler)',
            'smartfren' => 'Smartfren (Seluler)',
            'smart telecom' => 'Smartfren (Seluler)',
        ];

        foreach ($mobileProviders as $needle => $label) {
            if (str_contains($lower, $needle)) {
                return [$label, 'Seluler'];
            }
        }

        $fixedProviders = [
            'telekomunikasi indonesia' => 'Telkom / IndiHome',
            'telkom indonesia' => 'Telkom / IndiHome',
            'indihome' => 'Telkom / IndiHome',
            'biznet' => 'Biznet Networks',
            'supra prima' => 'Biznet Networks',
            'link net' => 'First Media / Link Net',
            'first media' => 'First Media / Link Net',
            'myrepublic' => 'MyRepublic Indonesia',
            'ekamas' => 'MyRepublic Indonesia',
            'mora telematika' => 'Moratelindo / Oxygen.id',
            'icon+' => 'ICONNET (PLN Icon Plus)',
            'indonesia comets' => 'ICONNET (PLN Icon Plus)',
            'cbn' => 'CBN Fiber',
            'indosat mega' => 'Indosat HiFi',
            'starlink' => 'Starlink Indonesia',
        ];

        foreach ($fixedProviders as $needle => $label) {
            if (str_contains($lower, $needle)) {
                return [$label, $isMobileFlag ? 'Seluler' : 'Broadband Wi-Fi'];
            }
        }

        if ($rawIsp === '') {
            return ['Tidak Terdeteksi / Offline', 'Broadband Wi-Fi'];
        }

        return [$rawIsp, $isMobileFlag ? 'Seluler' : 'Broadband Wi-Fi'];
    }

    /**
     * Build a clean OS + Device + Browser summary from User-Agent.
     */
    public function parseDeviceSummary(?string $ua): string
    {
        $ua = (string) $ua;
        if (trim($ua) === '') {
            return 'Perangkat Tidak Dikenal';
        }

        $os = 'OS Lain';
        $deviceType = 'Desktop';

        if (preg_match('/Android\s*([0-9.]+)?/i', $ua, $m)) {
            $os = 'Android' . (!empty($m[1]) ? ' ' . $m[1] : '');
            $deviceType = stripos($ua, 'Mobile') !== false ? 'HP' : 'Tablet';
        } elseif (preg_match('/iPhone|iPad/i', $ua, $m)) {
            $os = 'iOS';
            $deviceType = stripos($m[0], 'iPad') !== false ? 'Tablet' : 'iPhone';
        } elseif (preg_match('/Windows NT 10\.0/i', $ua)) {
            $os = 'Windows 10/11';
        } elseif (preg_match('/Mac OS X/i', $ua)) {
            $os = 'macOS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $os = 'Linux';
        }

        $browser = 'Browser';
        if (str_contains($ua, 'Edg/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/')) {
            $browser = str_contains($ua, 'Mobile') ? 'Chrome Mobile' : 'Chrome';
        } elseif (str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Safari/')) {
            $browser = 'Safari';
        }

        return "{$os} ({$deviceType}) • {$browser}";
    }

    /**
     * Gather full client audit metadata in one call.
     *
     * @return array{ip_address: string, isp_name: string, connection_type: string, device_info: string, user_agent: string}
     */
    public function inspectRequest(?Request $request = null): array
    {
        $request ??= request();
        $ip = $this->resolveClientIp($request);
        $ipInfo = $this->lookupIpInfo($ip);
        $ua = (string) ($request->userAgent() ?? '');

        return [
            'ip_address' => $ip,
            'isp_name' => $ipInfo['isp_name'],
            'connection_type' => $ipInfo['connection_type'],
            'device_info' => $this->parseDeviceSummary($ua),
            'user_agent' => $ua,
        ];
    }
}
