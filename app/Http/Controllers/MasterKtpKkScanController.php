<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\KtpKkScanService;
use App\Services\SecurityCryptoService;
use Illuminate\Http\Request;

class MasterKtpKkScanController extends Controller
{
    public function __construct(
        private readonly KtpKkScanService $scanner,
        private readonly SecurityCryptoService $crypto
    ) {}

    /**
     * Ekstrak teks hasil scan KTP / Kartu Keluarga (KK) menjadi kandidat 1 per 1 dan cocokkan ke database.
     */
    public function parseAndMatch(Request $request)
    {
        $data = $request->validate([
            'raw_text' => 'required|string|min:5|max:20000',
            'doc_type' => 'nullable|in:auto,ktp,kk',
        ], [
            'raw_text.required' => 'Teks hasil scan KTP/KK masih kosong. Silakan baca foto dengan OCR atau tempel teks dokumen.',
        ]);

        $parsed = $this->scanner->parseAndMatch(
            rawText: $data['raw_text'],
            docTypeHint: (string) ($data['doc_type'] ?? 'auto')
        );

        return response()->json([
            'ok' => true,
            'data' => $parsed,
        ]);
    }

    /**
     * Cek ulang kecocokan database untuk 1 kandidat setelah user mengoreksi NIK / Nama di preview.
     */
    public function matchSingle(Request $request)
    {
        $data = $request->validate([
            'nik' => 'nullable|string|max:25',
            'nama_lengkap' => 'nullable|string|max:150',
        ]);

        $match = $this->scanner->matchCandidate($data);

        return response()->json([
            'ok' => true,
            'db_match' => $match,
        ]);
    }

    /**
     * Simpan 1 data konsumen/anggota/petani hasil verifikasi preview scan KTP/KK.
     */
    public function saveSingle(Request $request)
    {
        $data = $request->validate([
            'save_mode' => 'required|in:create,update',
            'target_customer_id' => 'nullable|exists:customers,id',
            'nama_lengkap' => 'required|string|max:150',
            'asal_wilayah' => 'required|in:Warga Desa,Luar Desa',
            'rt' => ['nullable', 'regex:' . Customer::RT_RW_REGEX],
            'rw' => ['nullable', 'regex:' . Customer::RT_RW_REGEX],
            'no_whatsapp' => 'nullable|string|max:30',
            'nik' => 'nullable|digits:16',
            'kk' => 'nullable|digits:16',
            'alamat_singkat' => 'nullable|string|max:300',
            'is_anggota_koperasi' => 'nullable|boolean',
            'tanggal_bergabung' => 'nullable|date',
            'nomor_anggota' => 'nullable|string|max:60',
            'is_petani_erdkk' => 'nullable|boolean',
            'nama_poktan' => 'nullable|string|max:120',
            'no_reg_erdkk' => 'nullable|string|max:80',
            'luas_lahan_ha' => 'nullable|numeric|min:0',
            'kuota_pupuk_kg' => 'nullable|numeric|min:0',
        ], [
            'rt.regex' => 'Format RT wajib 3 digit angka standar KTP/Dukcapil (001–999, contoh: 001).',
            'rw.regex' => 'Format RW wajib 3 digit angka standar KTP/Dukcapil (001–999, contoh: 005).',
        ]);

        $saveMode = $data['save_mode'];
        $nik = trim((string) ($data['nik'] ?? ''));
        $kk = trim((string) ($data['kk'] ?? ''));
        $nikHash = $nik !== '' ? $this->crypto->hash($nik) : null;

        if ($saveMode === 'create') {
            if ($nikHash) {
                $duplicate = Customer::where('nik_hash', $nikHash)->first();
                if ($duplicate) {
                    return response()->json([
                        'ok' => false,
                        'message' => "NIK sudah terdaftar a.n. {$duplicate->nama_lengkap}. Pilih mode \"Perbarui Data Terdaftar\" agar tidak ganda.",
                    ], 422);
                }
            }
            $customer = new Customer();
            $action = 'created';
        } else {
            if (empty($data['target_customer_id'])) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Pilih data konsumen terdaftar yang akan diperbarui terlebih dahulu.',
                ], 422);
            }
            $customer = Customer::findOrFail($data['target_customer_id']);
            $action = 'updated';
        }

        if ($nik !== '') {
            $customer->nik_encrypted = $this->crypto->encrypt($nik);
            $customer->nik_hash = $nikHash;
            $customer->nik_masked = $this->crypto->mask($nik);
        }
        if ($kk !== '') {
            $cleanKk = preg_replace('/\D+/', '', $kk) ?: trim($kk);
            $customer->kk_encrypted = $this->crypto->encrypt($kk);
            $customer->kk_hash = $this->crypto->hash($cleanKk);
            $customer->kk_masked = $this->crypto->mask($kk);
        }

        $isAnggota = (bool) ($data['is_anggota_koperasi'] ?? false);
        $isPetani = (bool) ($data['is_petani_erdkk'] ?? false);
        $rawAlamat = trim((string) ($data['alamat_singkat'] ?? ''));
        [$extractedRt, $extractedRw, $cleanAlamat] = Customer::extractRtRwFromText($rawAlamat);
        $rt = Customer::normalizeRtRw($data['rt'] ?? null) ?? $extractedRt;
        $rw = Customer::normalizeRtRw($data['rw'] ?? null) ?? $extractedRw;

        if ($data['asal_wilayah'] === 'Warga Desa' && ($request->has('rt') || $request->has('rw')) && ($rt === null || $rw === null)) {
            return response()->json([
                'ok' => false,
                'message' => 'RT & RW wajib 3 digit standar KTP/Dukcapil (001–999) untuk Warga Desa.',
            ], 422);
        }

        if ($rt !== null || $rw !== null) {
            $rawAlamat = $cleanAlamat;
        }

        $customer->fill([
            'nama_lengkap' => trim($data['nama_lengkap']),
            'asal_wilayah' => $data['asal_wilayah'],
            'rt' => $rt,
            'rw' => $rw,
            'no_whatsapp' => trim((string) ($data['no_whatsapp'] ?? '')) ?: null,
            'alamat_singkat' => $rawAlamat !== '' ? $rawAlamat : null,
            'is_anggota_koperasi' => $isAnggota,
            'tanggal_bergabung' => $isAnggota ? (($data['tanggal_bergabung'] ?? null) ?: null) : null,
            'nomor_anggota' => $isAnggota ? (trim((string) ($data['nomor_anggota'] ?? '')) ?: null) : null,
            'is_petani_erdkk' => $isPetani,
            'nama_poktan' => $isPetani ? (trim((string) ($data['nama_poktan'] ?? '')) ?: null) : null,
            'no_reg_erdkk' => $isPetani ? (trim((string) ($data['no_reg_erdkk'] ?? '')) ?: null) : null,
            'luas_lahan_ha' => $isPetani ? ($data['luas_lahan_ha'] ?? null) : null,
            'kuota_pupuk_kg' => $isPetani ? ($data['kuota_pupuk_kg'] ?? null) : null,
            'is_active' => true,
        ])->save();

        return response()->json([
            'ok' => true,
            'action' => $action,
            'message' => $action === 'updated'
                ? "Data {$customer->nama_lengkap} berhasil diperbarui dari hasil scan."
                : "Data {$customer->nama_lengkap} berhasil ditambahkan ke database.",
            'customer' => [
                'id' => $customer->id,
                'nama_lengkap' => $customer->nama_lengkap,
                'nik_masked' => $customer->nik_masked ?: '-',
                'kk_masked' => $customer->kk_masked ?: '-',
                'asal_wilayah' => $customer->asal_wilayah,
                'rt' => $customer->rt,
                'rw' => $customer->rw,
                'no_whatsapp' => $customer->no_whatsapp ?: '',
                'is_anggota_koperasi' => (bool) $customer->is_anggota_koperasi,
                'is_petani_erdkk' => (bool) $customer->is_petani_erdkk,
                'nama_poktan' => $customer->nama_poktan ?: '',
                'kuota_pupuk_kg' => (float) ($customer->kuota_pupuk_kg ?? 0),
            ],
        ]);
    }
}
