<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class WilayahController extends Controller
{
    private const BASE_URL = 'https://api.kodewilayah.web.id';

    public function provinces(Request $request)
    {
        $items = $this->fetchAndCache('wilayah_provinces', '/provinces');
        return response()->json(['data' => $this->filterItems($items, $request->query('q'))]);
    }

    public function regencies(Request $request, string $provinceCode)
    {
        if (! preg_match('/^[0-9]+$/', $provinceCode)) {
            return response()->json(['data' => []]);
        }

        $items = $this->fetchAndCache("wilayah_regencies_{$provinceCode}", "/regencies/{$provinceCode}");
        return response()->json(['data' => $this->filterItems($items, $request->query('q'))]);
    }

    public function districts(Request $request, string $regencyCode)
    {
        if (! preg_match('/^[0-9]+$/', $regencyCode)) {
            return response()->json(['data' => []]);
        }

        $items = $this->fetchAndCache("wilayah_districts_{$regencyCode}", "/districts/{$regencyCode}");
        return response()->json(['data' => $this->filterItems($items, $request->query('q'))]);
    }

    public function villages(Request $request, string $districtCode)
    {
        if (! preg_match('/^[0-9]+$/', $districtCode)) {
            return response()->json(['data' => []]);
        }

        $items = $this->fetchAndCache("wilayah_villages_{$districtCode}", "/villages/{$districtCode}");
        return response()->json(['data' => $this->filterItems($items, $request->query('q'))]);
    }

    public function allRegencies(Request $request)
    {
        $all = Cache::remember('wilayah_all_regencies_v1', now()->addDays(7), function () {
            $provinces = $this->fetchAndCache('wilayah_provinces', '/provinces');
            if (empty($provinces)) {
                return [];
            }

            try {
                $responses = Http::pool(function (Pool $pool) use ($provinces) {
                    foreach ($provinces as $prov) {
                        $code = (string) ($prov['code'] ?? '');
                        if ($code !== '') {
                            $pool->as($code)->timeout(10)->get(self::BASE_URL."/regencies/{$code}");
                        }
                    }
                });

                $merged = [];
                foreach ($provinces as $prov) {
                    $code = (string) ($prov['code'] ?? '');
                    $provName = (string) ($prov['name'] ?? '');
                    $resp = $responses[$code] ?? null;
                    if ($resp && method_exists($resp, 'successful') && $resp->successful()) {
                        foreach ($resp->json('data', []) as $reg) {
                            $merged[] = [
                                'code' => (string) ($reg['code'] ?? ''),
                                'name' => (string) ($reg['name'] ?? ''),
                                'province' => $provName,
                            ];
                        }
                    }
                }

                return $merged;
            } catch (Throwable) {
                return [];
            }
        });

        $q = trim((string) $request->query('q', ''));
        $filtered = $this->filterItems($all, $q);

        return response()->json([
            'data' => array_slice($filtered, 0, $q === '' ? 100 : 60),
            'total' => count($filtered),
        ]);
    }

    private function fetchAndCache(string $cacheKey, string $path): array
    {
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        try {
            $resp = Http::timeout(10)->get(self::BASE_URL.$path);
            if ($resp->successful()) {
                $data = $resp->json('data');
                if (is_array($data) && ! empty($data)) {
                    $normalized = array_map(fn ($row) => [
                        'code' => (string) ($row['code'] ?? $row['kode'] ?? ''),
                        'name' => (string) ($row['name'] ?? $row['nama'] ?? ''),
                    ], $data);
                    Cache::put($cacheKey, $normalized, now()->addDays(7));
                    return $normalized;
                }
            }
        } catch (Throwable) {
        }

        return [];
    }

    private function filterItems(array $items, ?string $q): array
    {
        $q = trim((string) $q);
        if ($q === '') {
            return array_values($items);
        }

        $needle = mb_strtolower($q);
        return array_values(array_filter($items, function ($item) use ($needle) {
            return str_contains(mb_strtolower((string) ($item['name'] ?? '')), $needle)
                || str_contains(mb_strtolower((string) ($item['code'] ?? '')), $needle)
                || str_contains(mb_strtolower((string) ($item['province'] ?? '')), $needle);
        }));
    }
}
