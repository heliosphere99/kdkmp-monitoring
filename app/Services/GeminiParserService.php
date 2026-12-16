<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Umkm;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

class GeminiParserService
{
    public function __construct(
        private GeminiAiService $gemini,
        private SecurityCryptoService $crypto,
        private DynamicConfigService $config
    ) {}

    /**
     * Parsing 1 atau beberapa foto layar POS Agrinas menjadi daftar kandidat produk (stok selalu 0)
     * serta pencocokan otomatis terhadap tabel products di database.
     *
     * @param  array<int, UploadedFile|string>  $images
     * @return array<string, mixed>
     */
    public function parsePosProductImages(array $images, User $actor): array
    {
        $categories = Product::categoryNames(true);
        $units = Unit::query()->where('is_active', true)->orderBy('nama')->get(['id', 'kode', 'nama']);

        $prompt = "Anda adalah parser data inventaris POS Koperasi Agrinas yang sangat presisi.\n"
            ."Baca seluruh baris barang yang terlihat pada foto layar POS di lampiran dan kembalikan HANYA JSON object valid:\n"
            ."{\n"
            ."  \"items\": [\n"
            ."    {\n"
            ."      \"sku\": \"nilai kolom ID Inventory, contoh: 19351\",\n"
            ."      \"barcode\": \"nilai kolom Nomor SKU pada foto, contoh: PUPUK0005 (kosong jika tidak ada)\",\n"
            ."      \"nama\": \"nilai kolom Nama Barang persis tanpa nomor urut\",\n"
            ."      \"satuan\": \"nilai kolom Satuan, contoh: kg, pcs, btl, sak, tabung\",\n"
            ."      \"harga_jual\": 1800,\n"
            ."      \"kategori\": \"pilih 1 nama kategori paling cocok dari daftar database di bawah\",\n"
            ."      \"is_subsidi\": true,\n"
            ."      \"is_pupuk_subsidi\": true,\n"
            ."      \"is_gas_lpg\": false,\n"
            ."      \"is_ppn\": false,\n"
            ."      \"tax_label\": \"NON PPN atau PPN\"\n"
            ."    }\n"
            ."  ]\n"
            ."}\n\n"
            ."ATURAN PEMETAAN WAJIB:\n"
            ."1. Kolom 'ID Inventory' -> wajib isi ke 'sku'. Kolom 'Nomor SKU' -> isi ke 'barcode'.\n"
            ."2. 'harga_jual' berupa angka murni tanpa Rp/titik (misal 1.800 -> 1800; jika 0 tulis 0).\n"
            ."3. DILARANG KERAS mengekstrak angka stok atau kuantitas stok dari layar POS.\n"
            ."4. 'is_subsidi' = true untuk komoditas bersubsidi (Pupuk Urea, ZA, SP-36, NPK, Phonska, Petroganik, LPG 3 kg, Beras SPHP). 'is_pupuk_subsidi' = true khusus pupuk subsidi. 'is_gas_lpg' = true khusus gas LPG.\n"
            ."5. Baca label 'NON PPN' atau 'PPN' bila tercantum pada baris/layar.\n"
            ."6. Daftar Kategori Produk di database (pilih persis salah satu): ".json_encode($categories, JSON_UNESCAPED_UNICODE)."\n"
            ."7. Daftar Satuan aktif di database sebagai referensi penulisan: ".json_encode($units->map(fn ($u) => $u->nama.' ('.$u->kode.')')->values()->all(), JSON_UNESCAPED_UNICODE);

        $ai = $this->gemini->analyzeImagesWithJsonPrompt($images, $prompt, $actor, ['maxOutputTokens' => 8192]);
        $rawItems = $ai['data']['items'] ?? (is_array($ai['data']) && array_is_list($ai['data']) ? $ai['data'] : []);

        $existingProducts = Product::with(['unit', 'category'])->get();
        $bySku = $existingProducts->keyBy(fn (Product $p) => strtoupper(trim((string) $p->sku)));
        $byBarcode = $existingProducts
            ->filter(fn (Product $p) => trim((string) $p->barcode) !== '')
            ->keyBy(fn (Product $p) => strtoupper(trim((string) $p->barcode)));

        $rows = [];
        $seenKeys = [];

        foreach ((array) $rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
            $barcode = trim((string) ($row['barcode'] ?? ''));
            $nama = trim((string) ($row['nama'] ?? ''));
            if ($sku === '' && $nama === '') {
                continue;
            }

            $dedupeKey = ($sku !== '' ? $sku : $nama).'|'.strtoupper($barcode);
            if (isset($seenKeys[$dedupeKey])) {
                continue;
            }
            $seenKeys[$dedupeKey] = true;

            $satuan = $this->normalizeUnitLabel((string) ($row['satuan'] ?? 'Pcs'));
            $hargaJual = max(0, (float) preg_replace('/[^\d.]/', '', str_replace(',', '.', (string) ($row['harga_jual'] ?? 0))));
            $kategori = $this->resolveCategoryName((string) ($row['kategori'] ?? ''), $nama, $categories);

            $lowerNama = strtolower($nama);
            $isPupukSubsidi = (bool) ($row['is_pupuk_subsidi'] ?? false)
                || str_contains($lowerNama, 'urea')
                || str_contains($lowerNama, 'sp-36')
                || str_contains($lowerNama, 'sp36')
                || preg_match('/\bza\b/i', $nama) === 1
                || str_contains($lowerNama, 'npk')
                || str_contains($lowerNama, 'phonska');
            $isGasLpg = (bool) ($row['is_gas_lpg'] ?? false)
                || (str_contains($lowerNama, 'lpg') || str_contains($lowerNama, 'elpiji'));
            $isSubsidi = (bool) ($row['is_subsidi'] ?? false)
                || $isPupukSubsidi
                || str_contains($lowerNama, 'sphp')
                || ($isGasLpg && str_contains($lowerNama, '3'));

            $taxLabelRaw = strtoupper(trim((string) ($row['tax_label'] ?? '')));
            $isPpn = (bool) ($row['is_ppn'] ?? false);
            if ($taxLabelRaw === 'NON PPN' || str_contains($taxLabelRaw, 'NON')) {
                $isPpn = false;
                $taxLabel = 'NON PPN';
            } elseif ($taxLabelRaw === 'PPN' || $isPpn) {
                $isPpn = true;
                $taxLabel = 'PPN';
            } else {
                $taxLabel = 'NON PPN';
            }

            // Cocokkan ke database: SKU / ID Inventory atau Barcode Pabrik
            $matched = null;
            if ($sku !== '' && $bySku->has($sku)) {
                $matched = $bySku->get($sku);
            } elseif ($barcode !== '' && $byBarcode->has(strtoupper($barcode))) {
                $matched = $byBarcode->get(strtoupper($barcode));
            }

            $rows[] = [
                'sku' => $sku,
                'barcode' => $barcode,
                'nama' => $nama,
                'kategori' => $kategori,
                'satuan' => $satuan,
                'harga_jual' => $hargaJual,
                'is_subsidi' => $isSubsidi,
                'is_pupuk_subsidi' => $isPupukSubsidi,
                'is_gas_lpg' => $isGasLpg,
                'is_ppn' => $isPpn,
                'tax_label' => $taxLabel,
                'stok_awal' => 0,
                'match_status' => $matched ? 'existing' : 'new',
                'action' => $matched ? 'update' : 'create',
                'matched_product' => $matched ? [
                    'id' => $matched->id,
                    'sku' => $matched->sku,
                    'barcode' => $matched->barcode,
                    'nama' => $matched->nama,
                    'kategori' => $matched->category?->nama ?: $matched->kategori,
                    'satuan' => $matched->unit?->nama ?? '-',
                    'harga_jual' => (float) $matched->harga_jual,
                    'stok_total' => (float) $matched->stok_gudang + (float) $matched->stok_jual,
                ] : null,
            ];
        }

        return [
            'items' => $rows,
            'model' => $ai['model'],
            'latency_ms' => $ai['latency_ms'],
            'images_processed' => $ai['images_processed'],
            'temp_files_cleaned' => $ai['temp_files_cleaned'],
            'categories' => $categories,
        ];
    }

    /**
     * Parsing foto struk penjualan POS eksternal / Agrinas lalu mencocokkan item dengan Master Produk
     * serta mengecek duplikasi nomor struk di tabel sales.
     *
     * @return array<string, mixed>
     */
    public function parsePosReceiptImage(UploadedFile $image, User $actor): array
    {
        $products = Product::with('unit')->where('is_active', true)->orderBy('nama')->get();
        $catalogForPrompt = $products->map(fn (Product $p) => [
            'id' => $p->id,
            'sku' => $p->sku,
            'barcode' => $p->barcode ?: '',
            'name' => $p->nama,
            'unit' => $p->unit?->nama ?? '',
            'selling_price' => (float) $p->harga_jual,
            'is_subsidi' => (bool) ($p->is_subsidi || $p->is_pupuk_subsidi),
        ])->values()->all();

        $prompt = "Anda adalah parser struk penjualan POS Agrinas / KDKMP yang sangat akurat.\n"
            ."Ekstrak seluruh data dari foto struk pada lampiran dan cocokkan tiap item ke katalog Master Produk berikut.\n"
            ."Kembalikan HANYA JSON object valid dengan struktur persis:\n"
            ."{\n"
            ."  \"agrina_invoice_number\": \"nomor transaksi struk pada foto, contoh CO-131226-021965-083208 (atau kosong)\",\n"
            ."  \"transaction_datetime\": \"format YYYY-MM-DD HH:MM (WIB), misal 2026-12-13 08:32\",\n"
            ."  \"payment_method_label\": \"Tunai atau QRIS atau Transfer\",\n"
            ."  \"payment_type\": \"tunai atau non_tunai\",\n"
            ."  \"cash_received\": 150000,\n"
            ."  \"change_amount\": 16000,\n"
            ."  \"dpp\": null,\n"
            ."  \"ppn\": null,\n"
            ."  \"total_amount\": 134000,\n"
            ."  \"items\": [\n"
            ."    {\n"
            ."      \"matched_product_id\": 12,\n"
            ."      \"raw_name\": \"nama item yang tercetak di struk\",\n"
            ."      \"raw_code\": \"kode/sku di struk bila ada\",\n"
            ."      \"qty\": 2,\n"
            ."      \"unit_price\": 67000,\n"
            ."      \"subtotal\": 134000\n"
            ."    }\n"
            ."  ]\n"
            ."}\n\n"
            ."ATURAN PENCOCOKAN:\n"
            ."1. Pasangkan item struk dengan 'id' dari Master Produk aktif di bawah bila cocok (berdasarkan SKU, barcode, atau kemiripan nama barang). Jika benar-benar tidak ada di Master Produk, isi matched_product_id = null.\n"
            ."2. Konversikan bulan teks Indonesia (DES -> 12, JAN -> 01, OKT -> 10, dll.) ke YYYY-MM-DD HH:MM.\n"
            ."3. Daftar Master Produk Aktif: ".json_encode($catalogForPrompt, JSON_UNESCAPED_UNICODE);

        $ai = $this->gemini->analyzeImagesWithJsonPrompt([$image], $prompt, $actor, ['maxOutputTokens' => 4096]);
        $parsed = $ai['data'];

        $invoiceNum = trim((string) ($parsed['agrina_invoice_number'] ?? ''));
        $duplicateSale = null;
        if ($invoiceNum !== '') {
            $duplicateSale = Sale::query()
                ->where('agrina_invoice_number', $invoiceNum)
                ->orWhere('external_ref_number', $invoiceNum)
                ->first();
        }

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $dtInput = now($tz)->format('Y-m-d\TH:i');
        $rawDt = trim((string) ($parsed['transaction_datetime'] ?? ''));
        if ($rawDt !== '') {
            try {
                $dtInput = Carbon::parse($rawDt, $tz)->format('Y-m-d\TH:i');
            } catch (\Throwable) {
            }
        }

        $productsById = $products->keyBy('id');
        $matchedItems = [];
        $unmatchedItems = [];
        $hasSubsidiItem = false;

        foreach ((array) ($parsed['items'] ?? []) as $it) {
            if (! is_array($it)) {
                continue;
            }
            $qty = max(1, (int) round((float) ($it['qty'] ?? 1)));
            $rawName = trim((string) ($it['raw_name'] ?? ''));
            $rawCode = trim((string) ($it['raw_code'] ?? ''));
            $scannedPrice = $it['unit_price'] !== null ? max(0.0, (float) $it['unit_price']) : null;
            $subtotal = isset($it['subtotal']) ? max(0.0, (float) $it['subtotal']) : ($scannedPrice !== null ? $qty * $scannedPrice : 0);
            if ($scannedPrice === null && $subtotal > 0) {
                $scannedPrice = round($subtotal / $qty, 2);
            }

            $prod = null;
            if (! empty($it['matched_product_id']) && $productsById->has((int) $it['matched_product_id'])) {
                $prod = $productsById->get((int) $it['matched_product_id']);
            }
            if (! $prod && ($rawCode !== '' || $rawName !== '')) {
                $prod = $this->fallbackMatchProduct($products, $rawCode, $rawName);
            }

            if ($prod) {
                $masterPrice = (float) $prod->harga_jual;
                $effectivePrice = $scannedPrice !== null ? $scannedPrice : $masterPrice;
                $isSubsidi = (bool) ($prod->is_subsidi || $prod->is_pupuk_subsidi);
                if ($isSubsidi) {
                    $hasSubsidiItem = true;
                }

                $matchedItems[] = [
                    'product_id' => (string) $prod->id,
                    'product_name' => $prod->nama,
                    'raw_name' => $rawName,
                    'qty' => $qty,
                    'harga_satuan' => $effectivePrice,
                    'master_harga_jual' => $masterPrice,
                    'price_differs' => abs($effectivePrice - $masterPrice) >= 1,
                    'stok_jual' => (int) round((float) $prod->stok_jual),
                    'stock_insufficient' => $qty > (int) round((float) $prod->stok_jual),
                    'satuan' => $prod->unit?->nama ?? '',
                    'is_subsidi' => $isSubsidi,
                    'ai_price_override' => true,
                ];
            } else {
                $unmatchedItems[] = [
                    'raw_name' => $rawName ?: 'Item Struk Tidak Dikenal',
                    'raw_code' => $rawCode,
                    'qty' => $qty,
                    'unit_price' => (float) ($scannedPrice ?? 0),
                    'subtotal' => (float) $subtotal,
                ];
            }
        }

        // Cocokkan PaymentMethod
        $payType = strtolower(trim((string) ($parsed['payment_type'] ?? 'tunai')));
        $payLabel = strtolower(trim((string) ($parsed['payment_method_label'] ?? '')));
        $methods = PaymentMethod::where('is_active', true)->orderBy('tipe')->orderBy('nama')->get();
        $matchedPm = null;
        if (str_contains($payLabel, 'qris') || str_contains($payLabel, 'transfer') || $payType === 'non_tunai') {
            $matchedPm = $methods->first(fn ($m) => $m->tipe === 'non_tunai' && ($payLabel === '' || str_contains(strtolower($m->nama), $payLabel)))
                ?? $methods->firstWhere('tipe', 'non_tunai');
        } else {
            $matchedPm = $methods->firstWhere('tipe', 'tunai');
        }

        return [
            'ok' => true,
            'model' => $ai['model'],
            'latency_ms' => $ai['latency_ms'],
            'temp_files_cleaned' => $ai['temp_files_cleaned'],
            'agrina_invoice_number' => $invoiceNum,
            'duplicate_warning' => $duplicateSale ? [
                'is_duplicate' => true,
                'existing_no_nota' => $duplicateSale->no_nota,
                'existing_date' => format_tanggal_id($duplicateSale->tanggal_transaksi, true),
                'message' => "PERINGATAN DUPLIKAT: Struk Agrinas {$invoiceNum} sudah pernah dicatat pada Nota {$duplicateSale->no_nota} (".format_tanggal_id($duplicateSale->tanggal_transaksi, true).').',
            ] : ['is_duplicate' => false],
            'tanggal_transaksi' => $dtInput,
            'payment_method_id' => $matchedPm ? (string) $matchedPm->id : ($methods->first()?->id ? (string) $methods->first()->id : ''),
            'payment_type' => $matchedPm?->tipe ?? ($payType === 'non_tunai' ? 'non_tunai' : 'tunai'),
            'payment_method_label' => (string) ($parsed['payment_method_label'] ?? ($payType === 'non_tunai' ? 'Non-Tunai' : 'Tunai')),
            'cash_received' => isset($parsed['cash_received']) && is_numeric($parsed['cash_received']) ? (float) $parsed['cash_received'] : null,
            'change_amount' => isset($parsed['change_amount']) && is_numeric($parsed['change_amount']) ? (float) $parsed['change_amount'] : null,
            'dpp' => isset($parsed['dpp']) && is_numeric($parsed['dpp']) ? (float) $parsed['dpp'] : null,
            'ppn' => isset($parsed['ppn']) && is_numeric($parsed['ppn']) ? (float) $parsed['ppn'] : null,
            'total_amount' => isset($parsed['total_amount']) && is_numeric($parsed['total_amount']) ? (float) $parsed['total_amount'] : null,
            'items' => $matchedItems,
            'unmatched_items' => $unmatchedItems,
            'has_subsidi_item' => $hasSubsidiItem,
        ];
    }

    /**
     * Ekstrak data KTP / Kartu Keluarga via Gemini Vision AI dan cek duplikat NIK ke DB.
     *
     * @param  array<int, UploadedFile|string>  $images
     * @return array<string, mixed>
     */
    public function parseKtpKkImages(array $images, string $docTypeHint, string $context, User $actor): array
    {
        $prompt = "Anda adalah sistem OCR cerdas untuk dokumen kependudukan Indonesia (e-KTP dan Kartu Keluarga / KK).\n"
            ."Petunjuk jenis dokumen: {$docTypeHint}.\n"
            ."Ekstrak seluruh data yang terbaca secara presisi dan kembalikan HANYA JSON object valid:\n"
            ."{\n"
            ."  \"doc_type\": \"ktp atau kk\",\n"
            ."  \"no_kk\": \"16 digit nomor KK tanpa spasi jika dokumen berupa KK, atau null\",\n"
            ."  \"alamat_kk\": \"alamat lengkap KK jika ada\",\n"
            ."  \"rt_rw_kk\": \"misal 001/005\",\n"
            ."  \"kel_desa_kk\": \"nama kelurahan/desa\",\n"
            ."  \"kecamatan_kk\": \"nama kecamatan\",\n"
            ."  \"kab_kota_kk\": \"nama kabupaten/kota\",\n"
            ."  \"provinsi_kk\": \"nama provinsi\",\n"
            ."  \"people\": [\n"
            ."    {\n"
            ."      \"nik\": \"16 digit angka bersih tanpa spasi\",\n"
            ."      \"nama_lengkap\": \"Nama lengkap sesuai dokumen\",\n"
            ."      \"tempat_lahir\": \"Kota/Kabupaten lahir\",\n"
            ."      \"tanggal_lahir\": \"format YYYY-MM-DD, contoh 1992-08-17\",\n"
            ."      \"jenis_kelamin\": \"Laki-laki atau Perempuan\",\n"
            ."      \"agama\": \"Islam/Kristen/Katolik/Hindu/Buddha/Khonghucu atau kosong\",\n"
            ."      \"alamat\": \"Alamat jalan/dusun\",\n"
            ."      \"rt_rw\": \"format 001/005\",\n"
            ."      \"kel_desa\": \"nama kelurahan/desa\",\n"
            ."      \"kecamatan\": \"nama kecamatan\",\n"
            ."      \"kab_kota\": \"nama kabupaten/kota\",\n"
            ."      \"provinsi\": \"nama provinsi\",\n"
            ."      \"status_hubungan\": \"Kepala Keluarga / Istri / Anak / dll.\"\n"
            ."    }\n"
            ."  ]\n"
            ."}\n\n"
            ."ATURAN:\n"
            ."- Untuk KTP, isi array 'people' dengan 1 orang. Untuk KK, ekstrak seluruh baris anggota keluarga di tabel KK ke array 'people'.\n"
            ."- 'nik' dan 'no_kk' wajib hanya angka bersih tanpa spasi/tanda baca.";

        $ai = $this->gemini->analyzeImagesWithJsonPrompt($images, $prompt, $actor, ['maxOutputTokens' => 8192]);
        $data = $ai['data'];

        $noKk = preg_replace('/\D+/', '', (string) ($data['no_kk'] ?? ''));
        if (strlen($noKk) !== 16) {
            $noKk = strlen($noKk) > 0 ? substr($noKk, 0, 16) : '';
        }

        $docType = in_array(strtolower((string) ($data['doc_type'] ?? '')), ['ktp', 'kk'], true)
            ? strtolower((string) $data['doc_type'])
            : ($docTypeHint === 'kk' ? 'kk' : 'ktp');

        $rawPeople = $data['people'] ?? [];
        if (! is_array($rawPeople) || count($rawPeople) === 0) {
            if (! empty($data['nik']) || ! empty($data['nama_lengkap'])) {
                $rawPeople = [$data];
            }
        }

        $people = [];
        foreach ((array) $rawPeople as $p) {
            if (! is_array($p)) {
                continue;
            }
            $nik = preg_replace('/\D+/', '', (string) ($p['nik'] ?? ''));
            $nama = trim((string) ($p['nama_lengkap'] ?? ''));
            if ($nik === '' && $nama === '') {
                continue;
            }

            $rawAlamat = trim((string) ($p['alamat'] ?? ($data['alamat_kk'] ?? '')));
            $rawRtRw = trim((string) ($p['rt_rw'] ?? ($data['rt_rw_kk'] ?? '')));
            [$rt, $rw] = $this->parseRtRwPair($rawRtRw, $rawAlamat);

            $jkRaw = strtolower(trim((string) ($p['jenis_kelamin'] ?? '')));
            $jk = str_contains($jkRaw, 'perempuan') || $jkRaw === 'p' ? 'Perempuan' : 'Laki-laki';

            $tglLahir = '';
            $rawDob = trim((string) ($p['tanggal_lahir'] ?? ''));
            if ($rawDob !== '') {
                try {
                    $tglLahir = Carbon::parse($rawDob)->format('Y-m-d');
                } catch (\Throwable) {
                    if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $rawDob, $dm)) {
                        $tglLahir = "{$dm[3]}-{$dm[2]}-{$dm[1]}";
                    }
                }
            }

            $dup = $nik !== '' ? $this->checkNikDuplicates($nik, $context) : [
                'has_duplicate' => false,
                'target_duplicate' => false,
                'matches' => [],
                'message' => null,
            ];

            $kelDesa = trim((string) ($p['kel_desa'] ?? ($data['kel_desa_kk'] ?? '')));
            $kecamatan = trim((string) ($p['kecamatan'] ?? ($data['kecamatan_kk'] ?? '')));
            $wilayahCheck = $this->config->checkKtpWilayahDesa($kelDesa, $kecamatan);

            $people[] = [
                'nik' => $nik,
                'no_kk' => $noKk,
                'nama_lengkap' => $nama,
                'tempat_lahir' => trim((string) ($p['tempat_lahir'] ?? '')),
                'tanggal_lahir' => $tglLahir,
                'jenis_kelamin' => $jk,
                'agama' => trim((string) ($p['agama'] ?? 'Islam')) ?: 'Islam',
                'alamat' => $rawAlamat,
                'rt' => $rt ?? '',
                'rw' => $rw ?? '',
                'rt_rw' => ($rt && $rw) ? "{$rt}/{$rw}" : $rawRtRw,
                'kel_desa' => $kelDesa,
                'kecamatan' => $kecamatan,
                'kab_kota' => trim((string) ($p['kab_kota'] ?? ($data['kab_kota_kk'] ?? ''))),
                'provinsi' => trim((string) ($p['provinsi'] ?? ($data['provinsi_kk'] ?? ''))),
                'status_hubungan' => trim((string) ($p['status_hubungan'] ?? '')),
                'asal_wilayah' => $wilayahCheck['asal_wilayah'],
                'wilayah_check' => $wilayahCheck,
                'duplicate' => $dup,
            ];
        }

        if (count($people) > 1) {
            $docType = 'kk';
        }

        return [
            'ok' => true,
            'model' => $ai['model'],
            'latency_ms' => $ai['latency_ms'],
            'temp_files_cleaned' => $ai['temp_files_cleaned'],
            'doc_type' => $docType,
            'no_kk' => $noKk,
            'coop_wilayah' => [
                'desa' => trim((string) $this->config->get('gerai_kelurahan_nama', '')),
                'kecamatan' => trim((string) $this->config->get('gerai_kecamatan_nama', '')),
            ],
            'people' => $people,
        ];
    }

    /**
     * Cek duplikat NIK pada tabel customers, umkms, dan employees.
     *
     * @return array<string, mixed>
     */
    public function checkNikDuplicates(string $nik, string $context = 'all'): array
    {
        $cleanNik = preg_replace('/\D+/', '', $nik);
        if ($cleanNik === '') {
            return ['has_duplicate' => false, 'target_duplicate' => false, 'matches' => [], 'message' => null];
        }

        $nikHash = $this->crypto->hash($cleanNik);
        $matches = [];
        $targetDup = false;

        $cust = Customer::where('nik_hash', $nikHash)->first();
        if ($cust) {
            $matches[] = [
                'table' => 'customer',
                'id' => $cust->id,
                'nama' => $cust->nama_lengkap,
                'detail' => $cust->asal_wilayah.($cust->rt_rw_label !== '-' ? ' • '.$cust->rt_rw_label : ''),
                'label' => "Master Warga/Konsumen ({$cust->nama_lengkap})",
            ];
            if (in_array($context, ['customer', 'quick_customer', 'all'], true)) {
                $targetDup = true;
            }
        }

        $umkm = Umkm::where('nik', $cleanNik)->first();
        if ($umkm) {
            $matches[] = [
                'table' => 'umkm',
                'id' => $umkm->id,
                'nama' => $umkm->owner_name,
                'detail' => $umkm->business_name,
                'label' => "Data UMKM ({$umkm->business_name} a.n. {$umkm->owner_name})",
            ];
            if (in_array($context, ['umkm', 'all'], true)) {
                $targetDup = true;
            }
        }

        $emp = Employee::where('nik_hash', $nikHash)->first();
        if ($emp) {
            $matches[] = [
                'table' => 'sdm',
                'id' => $emp->id,
                'nama' => $emp->nama_lengkap,
                'detail' => $emp->no_pegawai.' • '.$emp->jabatan,
                'label' => "SDM/Pegawai ({$emp->nama_lengkap} - {$emp->no_pegawai})",
            ];
            if (in_array($context, ['sdm', 'all'], true)) {
                $targetDup = true;
            }
        }

        $msg = null;
        if (count($matches) > 0) {
            $labels = collect($matches)->pluck('label')->implode(', ');
            $msg = "NIK {$cleanNik} sudah terdaftar di: {$labels}. Periksa kembali agar tidak terjadi duplikasi data.";
        }

        return [
            'has_duplicate' => count($matches) > 0,
            'target_duplicate' => $targetDup,
            'matches' => $matches,
            'message' => $msg,
        ];
    }

    /**
     * Resolve atau buat Unit baru secara otomatis dari label satuan hasil scan POS.
     */
    public function resolveOrCreateUnit(string $satuanLabel): Unit
    {
        $raw = trim($satuanLabel);
        $lower = strtolower($raw);

        $aliasMap = [
            'kg' => ['kode' => 'KG', 'nama' => 'Kg'],
            'kilogram' => ['kode' => 'KG', 'nama' => 'Kg'],
            'gr' => ['kode' => 'GR', 'nama' => 'Gram'],
            'gram' => ['kode' => 'GR', 'nama' => 'Gram'],
            'pcs' => ['kode' => 'PCS', 'nama' => 'Pcs'],
            'pc' => ['kode' => 'PCS', 'nama' => 'Pcs'],
            'buah' => ['kode' => 'PCS', 'nama' => 'Pcs'],
            'btl' => ['kode' => 'BTL', 'nama' => 'Botol'],
            'botol' => ['kode' => 'BTL', 'nama' => 'Botol'],
            'ltr' => ['kode' => 'LTR', 'nama' => 'Liter'],
            'liter' => ['kode' => 'LTR', 'nama' => 'Liter'],
            'sak' => ['kode' => 'SAK', 'nama' => 'Sak'],
            'karung' => ['kode' => 'KRG', 'nama' => 'Karung'],
            'tabung' => ['kode' => 'TBG', 'nama' => 'Tabung'],
            'tbg' => ['kode' => 'TBG', 'nama' => 'Tabung'],
            'dus' => ['kode' => 'DUS', 'nama' => 'Dus'],
            'pack' => ['kode' => 'PCK', 'nama' => 'Pack'],
            'pak' => ['kode' => 'PCK', 'nama' => 'Pack'],
            'bks' => ['kode' => 'BKS', 'nama' => 'Bungkus'],
            'bungkus' => ['kode' => 'BKS', 'nama' => 'Bungkus'],
            'sachet' => ['kode' => 'SCH', 'nama' => 'Sachet'],
        ];

        $mapped = $aliasMap[$lower] ?? null;
        $searchKode = $mapped ? $mapped['kode'] : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?: 'UNIT', 0, 12));
        $searchNama = $mapped ? $mapped['nama'] : ($raw !== '' ? ucwords($raw) : 'Pcs');

        $found = Unit::query()
            ->whereRaw('LOWER(kode) = ?', [$lower])
            ->orWhereRaw('LOWER(nama) = ?', [$lower])
            ->orWhereRaw('LOWER(kode) = ?', [strtolower($searchKode)])
            ->orWhereRaw('LOWER(nama) = ?', [strtolower($searchNama)])
            ->first();

        if ($found) {
            return $found;
        }

        // Hindari bentrok kode unique
        $uniqueKode = $searchKode;
        $seq = 1;
        while (Unit::whereRaw('LOWER(kode) = ?', [strtolower($uniqueKode)])->exists()) {
            $uniqueKode = substr($searchKode, 0, 10).$seq;
            $seq++;
        }

        return Unit::create([
            'kode' => $uniqueKode,
            'nama' => $searchNama,
            'keterangan' => 'Dibuat otomatis dari hasil scan AI POS',
            'is_active' => true,
        ]);
    }

    private function normalizeUnitLabel(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 'Pcs';
        }
        $lower = strtolower($clean);

        return match ($lower) {
            'kg', 'kilogram' => 'kg',
            'pcs', 'pc' => 'pcs',
            'btl', 'botol' => 'btl',
            'ltr', 'liter' => 'ltr',
            default => $clean,
        };
    }

    /**
     * @param  array<int, string>  $categories
     */
    private function resolveCategoryName(string $candidate, string $productName, array $categories): string
    {
        foreach ($categories as $cat) {
            if (strcasecmp(trim($candidate), trim($cat)) === 0) {
                return $cat;
            }
        }

        $lowerName = strtolower($productName.' '.$candidate);
        if (str_contains($lowerName, 'urea') || str_contains($lowerName, 'za') || str_contains($lowerName, 'sp-36') || str_contains($lowerName, 'npk') || str_contains($lowerName, 'pupuk')) {
            foreach ($categories as $cat) {
                if (str_contains(strtolower($cat), 'pupuk')) {
                    return $cat;
                }
            }
        }
        if (str_contains($lowerName, 'gas') || str_contains($lowerName, 'lpg')) {
            foreach ($categories as $cat) {
                if (str_contains(strtolower($cat), 'gas') || str_contains(strtolower($cat), 'lpg')) {
                    return $cat;
                }
            }
        }
        if (str_contains($lowerName, 'beras') || str_contains($lowerName, 'minyak') || str_contains($lowerName, 'gula')) {
            foreach ($categories as $cat) {
                if (str_contains(strtolower($cat), 'sembako')) {
                    return $cat;
                }
            }
        }

        return $categories[0] ?? 'Sembako';
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function fallbackMatchProduct(\Illuminate\Support\Collection $products, string $rawCode, string $rawName): ?Product
    {
        $codeUpper = strtoupper(trim($rawCode));
        if ($codeUpper !== '') {
            $byCode = $products->first(fn (Product $p) => strtoupper((string) $p->sku) === $codeUpper || strtoupper((string) $p->barcode) === $codeUpper);
            if ($byCode) {
                return $byCode;
            }
        }

        $nameLower = strtolower(trim($rawName));
        if ($nameLower === '') {
            return null;
        }

        return $products->first(fn (Product $p) => strtolower($p->nama) === $nameLower)
            ?? $products->first(fn (Product $p) => str_contains(strtolower($p->nama), $nameLower) || str_contains($nameLower, strtolower($p->nama)));
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function parseRtRwPair(string $rawRtRw, string $alamat): array
    {
        if (preg_match('/(\d{1,3})\s*[\/\-\s]+\s*(\d{1,3})/', $rawRtRw, $m)) {
            return [Customer::normalizeRtRw($m[1]), Customer::normalizeRtRw($m[2])];
        }
        [$rt, $rw] = Customer::extractRtRwFromText($alamat);

        return [$rt, $rw];
    }
}
