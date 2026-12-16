<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiQuotaExhaustedException;
use App\Services\GeminiParserService;
use Illuminate\Http\Request;
use Throwable;

class AiIdentityScanController extends Controller
{
    public function scan(Request $request, GeminiParserService $parser)
    {
        $user = $request->user();
        $allowed = $user && (
            $user->isManager()
            || kdkmp_can('umkm', 'can_create')
            || kdkmp_can('umkm', 'can_edit')
            || kdkmp_can('sdm', 'can_create')
            || kdkmp_can('sdm', 'can_edit')
            || kdkmp_can('master', 'can_create')
            || kdkmp_can('penjualan', 'can_create')
        );
        abort_unless($allowed, 403, 'Anda tidak memiliki izin menggunakan pemindai KTP/KK AI.');

        $validated = $request->validate([
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'photo_data_url' => ['nullable', 'string'],
            'doc_type' => ['nullable', 'in:auto,ktp,kk'],
            'context' => ['nullable', 'in:umkm,sdm,customer,quick_customer,all'],
        ]);

        $inputs = [];
        if ($request->hasFile('photos')) {
            $inputs = $request->file('photos', []);
        } elseif ($request->hasFile('photo')) {
            $inputs = [$request->file('photo')];
        } elseif (! empty($validated['photo_data_url'])) {
            $inputs = [$validated['photo_data_url']];
        }

        if (count($inputs) === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'Pilih atau ambil foto KTP / Kartu Keluarga terlebih dahulu.',
            ], 422);
        }

        try {
            $res = $parser->parseKtpKkImages(
                $inputs,
                (string) ($validated['doc_type'] ?? 'auto'),
                (string) ($validated['context'] ?? 'all'),
                $user
            );

            return response()->json($res);
        } catch (GeminiQuotaExhaustedException $e) {
            return response()->json($e->toArray(), 429);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal memindai foto KTP / KK dengan AI.'),
            ], 422);
        }
    }
}
