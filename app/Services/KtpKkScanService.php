<?php

namespace App\Services;

use App\Models\Customer;

class KtpKkScanService
{
    public function __construct(
        private readonly SecurityCryptoService $crypto,
        private readonly DynamicConfigService $config
    ) {}

    /**
     * Parse raw OCR text from Indonesian e-KTP or Kartu Keluarga (KK) into 1-by-1 candidate records
     * and enrich every candidate with database matching metadata.
     *
     * @return array{doc_type: string, no_kk: string, alamat_singkat: string, asal_wilayah: string, candidates: array<int, array<string, mixed>>}
     */
    public function parseAndMatch(string $rawText, string $docTypeHint = 'auto'): array
    {
        $normalized = $this->normalizeOcrText($rawText);
        $homeDesa = trim((string) $this->config->get('gerai_kelurahan_nama', 'Lawatan'));

        $docType = in_array($docTypeHint, ['ktp', 'kk'], true)
            ? $docTypeHint
            : $this->detectDocumentType($normalized);

        $parsed = $docType === 'kk'
            ? $this->parseKartuKeluarga($normalized, $homeDesa)
            : $this->parseKtp($normalized, $homeDesa);

        $candidates = array_map(
            fn (array $cand) => array_merge($cand, ['db_match' => $this->matchCandidate($cand)]),
            $parsed['candidates']
        );

        return [
            'doc_type' => $docType,
            'no_kk' => $parsed['no_kk'],
            'rt' => $parsed['rt'] ?? '',
            'rw' => $parsed['rw'] ?? '',
            'alamat_singkat' => $parsed['alamat_singkat'],
            'asal_wilayah' => $parsed['asal_wilayah'],
            'candidates' => array_values($candidates),
        ];
    }

    /**
     * Match a single candidate (by exact 16-digit nik_hash and/or similar nama_lengkap) against customers table.
     */
    public function matchCandidate(array $candidate): array
    {
        $nik = preg_replace('/\D/', '', (string) ($candidate['nik'] ?? ''));
        $nama = trim((string) ($candidate['nama_lengkap'] ?? ''));

        $exactCustomer = null;
        if (strlen($nik) === 16) {
            $nikHash = $this->crypto->hash($nik);
            $exactCustomer = Customer::where('nik_hash', $nikHash)->first();
        }

        if ($exactCustomer) {
            return [
                'status' => 'exact_nik',
                'label' => 'Sudah Terdaftar (NIK Cocok)',
                'matched' => $this->formatMatchedCustomer($exactCustomer),
                'similar' => [],
            ];
        }

        $similarCustomers = [];
        if ($nama !== '' && mb_strlen($nama) >= 3) {
            $tokens = array_values(array_filter(
                preg_split('/\s+/', strtoupper($nama)) ?: [],
                fn (string $t) => mb_strlen($t) >= 3 && ! in_array($t, ['BIN', 'BINTI', 'DRS', 'HJ'], true)
            ));

            $query = Customer::query();
            $query->where(function ($sub) use ($nama, $tokens) {
                $sub->whereRaw('LOWER(nama_lengkap) LIKE ?', ['%'.strtolower($nama).'%']);
                foreach (array_slice($tokens, 0, 2) as $tok) {
                    $sub->orWhereRaw('LOWER(nama_lengkap) LIKE ?', ['%'.strtolower($tok).'%']);
                }
            });

            $similarCustomers = $query->orderBy('nama_lengkap')
                ->limit(5)
                ->get()
                ->map(fn (Customer $c) => $this->formatMatchedCustomer($c))
                ->values()
                ->all();
        }

        if (! empty($similarCustomers)) {
            return [
                'status' => 'name_similar',
                'label' => 'Ditemukan Nama Mirip di Database',
                'matched' => $similarCustomers[0],
                'similar' => $similarCustomers,
            ];
        }

        return [
            'status' => 'new',
            'label' => 'Belum Terdaftar (Data Baru)',
            'matched' => null,
            'similar' => [],
        ];
    }

    private function formatMatchedCustomer(Customer $c): array
    {
        return [
            'id' => $c->id,
            'nama_lengkap' => $c->nama_lengkap,
            'asal_wilayah' => $c->asal_wilayah,
            'rt' => $c->rt ?: '',
            'rw' => $c->rw ?: '',
            'rt_rw_label' => $c->rt_rw_label,
            'no_whatsapp' => $c->no_whatsapp ?: '',
            'alamat_singkat' => $c->alamat_singkat ?: '',
            'nik_masked' => $c->nik_masked ?: '-',
            'kk_masked' => $c->kk_masked ?: '-',
            'is_anggota_koperasi' => (bool) $c->is_anggota_koperasi,
            'tanggal_bergabung' => $c->tanggal_bergabung ? $c->tanggal_bergabung->format('Y-m-d') : '',
            'nomor_anggota' => $c->nomor_anggota ?: '',
            'is_petani_erdkk' => (bool) $c->is_petani_erdkk,
            'nama_poktan' => $c->nama_poktan ?: '',
            'no_reg_erdkk' => $c->no_reg_erdkk ?: '',
            'luas_lahan_ha' => $c->luas_lahan_ha !== null ? (string) $c->luas_lahan_ha : '',
            'kuota_pupuk_kg' => $c->kuota_pupuk_kg !== null ? (string) $c->kuota_pupuk_kg : '',
            'is_active' => (bool) $c->is_active,
        ];
    }

    private function detectDocumentType(string $text): string
    {
        $upper = strtoupper($text);
        if (str_contains($upper, 'KARTU KELUARGA')
            || str_contains($upper, 'KEPALA KELUARGA')
            || str_contains($upper, 'HUBUNGAN DALAM KELUARGA')
            || str_contains($upper, 'STATUS PERKAWINAN')
        ) {
            return 'kk';
        }

        preg_match_all('/\b\d{16}\b/', $text, $matches);
        if (count(array_unique($matches[0] ?? [])) >= 2) {
            return 'kk';
        }

        return 'ktp';
    }

    private function parseKtp(string $text, string $homeDesa): array
    {
        $lines = $this->splitLines($text);
        $nik = $this->extractNikFromKtp($lines, $text);
        $nama = $this->extractLabeledValue($lines, ['NAMA']);

        if ($nama === '') {
            // Fallback: line immediately after NIK line
            foreach ($lines as $idx => $line) {
                if ($nik !== '' && str_contains(preg_replace('/\D/', '', $line), substr($nik, 0, 10))) {
                    $next = trim((string) ($lines[$idx + 1] ?? ''));
                    if ($next !== '' && ! preg_match('/^(TEMPAT|TTL|JENIS|ALAMAT)/i', $next)) {
                        $nama = $next;
                        break;
                    }
                }
            }
        }
        $nama = $this->cleanPersonName($nama);

        $alamat = $this->extractLabeledValue($lines, ['ALAMAT']);
        $rtRwRaw = $this->extractLabeledValue($lines, ['RT/RW', 'RTRW', 'RT / RW']);
        $kelDesa = $this->extractLabeledValue($lines, ['KEL/DESA', 'KEL DESA', 'DESA/KELURAHAN', 'KELURAHAN', 'DESA']);
        $kecamatan = $this->extractLabeledValue($lines, ['KECAMATAN']);

        $wilayahCheck = $this->config->checkKtpWilayahDesa($kelDesa, $kecamatan);
        $asalWilayah = $wilayahCheck['asal_wilayah'] !== ''
            ? $wilayahCheck['asal_wilayah']
            : $this->inferAsalWilayah($kelDesa.' '.$alamat.' '.$text, $homeDesa);
        [$rt, $rw] = $this->extractRtRwPair($rtRwRaw);
        $alamatSingkat = $this->buildAlamatSingkat($alamat, '', $kelDesa, $kecamatan);

        return [
            'no_kk' => '',
            'rt' => $rt,
            'rw' => $rw,
            'alamat_singkat' => $alamatSingkat,
            'asal_wilayah' => $asalWilayah,
            'wilayah_check' => $wilayahCheck,
            'candidates' => [
                [
                    'uid' => 'ktp-1',
                    'source_type' => 'ktp',
                    'nama_lengkap' => $nama,
                    'nik' => $nik,
                    'kk' => '',
                    'asal_wilayah' => $asalWilayah,
                    'wilayah_check' => $wilayahCheck,
                    'rt' => $rt,
                    'rw' => $rw,
                    'alamat_singkat' => $alamatSingkat,
                    'no_whatsapp' => '',
                ],
            ],
        ];
    }

    private function parseKartuKeluarga(string $text, string $homeDesa): array
    {
        $lines = $this->splitLines($text);
        $noKk = $this->extractKkNumber($lines, $text);

        $alamat = $this->extractLabeledValue($lines, ['ALAMAT']);
        $rtRwRaw = $this->extractLabeledValue($lines, ['RT/RW', 'RTRW', 'RT / RW']);
        $kelDesa = $this->extractLabeledValue($lines, ['DESA/KELURAHAN', 'KEL/DESA', 'DESA', 'KELURAHAN']);
        $kecamatan = $this->extractLabeledValue($lines, ['KECAMATAN']);
        $wilayahCheck = $this->config->checkKtpWilayahDesa($kelDesa, $kecamatan);
        $asalWilayah = $wilayahCheck['asal_wilayah'] !== ''
            ? $wilayahCheck['asal_wilayah']
            : $this->inferAsalWilayah($kelDesa.' '.$alamat.' '.$text, $homeDesa);
        [$rt, $rw] = $this->extractRtRwPair($rtRwRaw);
        $alamatSingkat = $this->buildAlamatSingkat($alamat, '', $kelDesa, $kecamatan);

        $candidates = [];
        $seenNiks = [];

        foreach ($lines as $idx => $line) {
            // Fix common OCR noise inside numeric blocks (only for extracting 16-digit NIK)
            $lineFixedDigits = $this->fixNumericOcrTokens($line);
            if (! preg_match_all('/\b(\d{16})\b/', $lineFixedDigits, $m)) {
                continue;
            }

            foreach ($m[1] as $digit16) {
                if ($digit16 === $noKk && preg_match('/\b(NO\.?|KARTU\s+KELUARGA)\b/i', $line)) {
                    continue;
                }
                if ($digit16 === $noKk && empty($candidates) && $idx < 5) {
                    continue;
                }
                if (isset($seenNiks[$digit16])) {
                    continue;
                }
                $seenNiks[$digit16] = true;

                // Extract name on same line before NIK, or fallback to preceding line
                $pos = strpos($lineFixedDigits, $digit16);
                $beforeNik = $pos !== false ? substr($line, 0, $pos) : '';
                $candidateName = $this->cleanPersonName($beforeNik);

                if ($candidateName === '' && $idx > 0) {
                    $prevLine = trim((string) ($lines[$idx - 1] ?? ''));
                    if (! preg_match('/\d{12,}/', $this->fixNumericOcrTokens($prevLine))
                        && ! preg_match('/^(NIK|NAMA\s+LENGKAP|JENIS\s+KELAMIN|NO\.?)/i', $prevLine)
                    ) {
                        $candidateName = $this->cleanPersonName($prevLine);
                    }
                }

                $candidates[] = [
                    'uid' => 'kk-'.(count($candidates) + 1),
                    'source_type' => 'kk',
                    'nama_lengkap' => $candidateName,
                    'nik' => $digit16,
                    'kk' => $noKk,
                    'asal_wilayah' => $asalWilayah,
                    'wilayah_check' => $wilayahCheck,
                    'rt' => $rt,
                    'rw' => $rw,
                    'alamat_singkat' => $alamatSingkat,
                    'no_whatsapp' => '',
                ];
            }
        }

        // If header read Kepala Keluarga name even when member table NIK failed OCR
        if (empty($candidates)) {
            $kepalaNama = $this->cleanPersonName($this->extractLabeledValue($lines, ['NAMA KEPALA KELUARGA', 'KEPALA KELUARGA']));
            $candidates[] = [
                'uid' => 'kk-1',
                'source_type' => 'kk',
                'nama_lengkap' => $kepalaNama,
                'nik' => '',
                'kk' => $noKk,
                'asal_wilayah' => $asalWilayah,
                'wilayah_check' => $wilayahCheck,
                'rt' => $rt,
                'rw' => $rw,
                'alamat_singkat' => $alamatSingkat,
                'no_whatsapp' => '',
            ];
        }

        return [
            'no_kk' => $noKk,
            'rt' => $rt,
            'rw' => $rw,
            'alamat_singkat' => $alamatSingkat,
            'asal_wilayah' => $asalWilayah,
            'wilayah_check' => $wilayahCheck,
            'candidates' => $candidates,
        ];
    }

    private function normalizeOcrText(string $raw): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $raw);

        return trim($text);
    }

    private function splitLines(string $text): array
    {
        return array_values(array_filter(
            array_map('trim', explode("\n", $text)),
            fn (string $l) => $l !== ''
        ));
    }

    private function fixNumericOcrTokens(string $input): string
    {
        // Only normalize ambiguous characters inside mostly-numeric tokens >= 10 chars
        return (string) preg_replace_callback('/[0-9OolISsBbZzGq]{12,}/', function ($m) {
            return strtr($m[0], [
                'O' => '0', 'o' => '0',
                'l' => '1', 'I' => '1',
                'S' => '5', 's' => '5',
                'B' => '8',
                'Z' => '2', 'z' => '2',
                'G' => '6', 'q' => '9',
            ]);
        }, $input);
    }

    private function extractNikFromKtp(array $lines, string $fullText): string
    {
        foreach ($lines as $line) {
            if (preg_match('/\bNIK\b/i', $line)) {
                $fixed = $this->fixNumericOcrTokens($line);
                if (preg_match('/(\d{16})/', $fixed, $m)) {
                    return $m[1];
                }
            }
        }
        $fixedAll = $this->fixNumericOcrTokens($fullText);
        if (preg_match('/\b(\d{16})\b/', $fixedAll, $m)) {
            return $m[1];
        }

        return '';
    }

    private function extractKkNumber(array $lines, string $fullText): string
    {
        foreach (array_slice($lines, 0, 8) as $line) {
            $fixed = $this->fixNumericOcrTokens($line);
            if (preg_match('/(\d{16})/', $fixed, $m)) {
                return $m[1];
            }
        }
        $fixedAll = $this->fixNumericOcrTokens($fullText);
        if (preg_match('/\b(\d{16})\b/', $fixedAll, $m)) {
            return $m[1];
        }

        return '';
    }

    private function extractLabeledValue(array $lines, array $labels): string
    {
        foreach ($lines as $line) {
            foreach ($labels as $lbl) {
                $pattern = '/^'.preg_quote($lbl, '/').'\s*[:=\-]?\s*(.+)$/i';
                if (preg_match($pattern, $line, $m)) {
                    return trim($m[1], " \t:-");
                }
                $inlinePattern = '/\b'.preg_quote($lbl, '/').'\s*[:=]\s*([^\n]+)/i';
                if (preg_match($inlinePattern, $line, $m)) {
                    return trim($m[1], " \t:-");
                }
            }
        }

        return '';
    }

    private function cleanPersonName(string $raw): string
    {
        $clean = preg_replace('/^\s*\d+[\.\)\-]?\s*/', '', trim($raw));
        $clean = preg_replace('/\b(LAKI[\s\-]*LAKI|PEREMPUAN|ISLAM|KRISTEN|KATOLIK|HINDU|BUDDHA|KAWIN|BELUM\s+KAWIN)\b.*$/i', '', (string) $clean);
        $clean = preg_replace('/[^A-Za-zÀ-ÿ\s\'.,]/u', ' ', (string) $clean);
        $clean = preg_replace('/\s+/', ' ', (string) $clean);
        $clean = trim((string) $clean, " .,\t");

        if ($clean === '' || mb_strlen($clean) < 2) {
            return '';
        }

        return mb_convert_case(mb_strtolower($clean), MB_CASE_TITLE, 'UTF-8');
    }

    private function inferAsalWilayah(string $addressText, string $homeDesa): string
    {
        if ($homeDesa !== '' && stripos($addressText, $homeDesa) !== false) {
            return 'Warga Desa';
        }
        if (preg_match('/\b(DESA|KEL\/DESA|KELURAHAN)\b/i', $addressText) && $homeDesa !== '') {
            return 'Luar Desa';
        }

        return 'Warga Desa';
    }

    private function buildAlamatSingkat(string $alamat, string $rtRwRaw, string $kelDesa, string $kecamatan): string
    {
        $parts = [];
        $alamatClean = trim($alamat, " ,");
        if ($alamatClean !== '') {
            $parts[] = $alamatClean;
        }

        if ($rtRwRaw !== '' && preg_match('/(\d{1,3})\s*[\/\-\s]\s*(\d{1,3})/', $rtRwRaw, $m)) {
            $rt = Customer::normalizeRtRw($m[1]);
            $rw = Customer::normalizeRtRw($m[2]);
            if ($rt && $rw) {
                $parts[] = "RT {$rt}/RW {$rw}";
            }
        }

        if ($kelDesa !== '') {
            $kelClean = mb_convert_case(mb_strtolower(trim($kelDesa)), MB_CASE_TITLE, 'UTF-8');
            if ($alamatClean === '' || stripos($alamatClean, $kelClean) === false) {
                $parts[] = "Desa {$kelClean}";
            }
        }

        if ($kecamatan !== '') {
            $kecClean = mb_convert_case(mb_strtolower(trim($kecamatan)), MB_CASE_TITLE, 'UTF-8');
            if ($alamatClean === '' || stripos($alamatClean, $kecClean) === false) {
                $parts[] = "Kec. {$kecClean}";
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractRtRwPair(string $rtRwRaw): array
    {
        if ($rtRwRaw !== '' && preg_match('/(\d{1,3})\s*[\/\-\s]\s*(\d{1,3})/', $rtRwRaw, $m)) {
            return [
                Customer::normalizeRtRw($m[1]) ?? '',
                Customer::normalizeRtRw($m[2]) ?? '',
            ];
        }

        return ['', ''];
    }
}
