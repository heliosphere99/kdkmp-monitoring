<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StbExcelService
{
    public function __construct(private readonly DynamicConfigService $config) {}

    /**
     * Build exported .xlsx spreadsheet honoring active filters on /stb.
     */
    public function buildExportSpreadsheet(Request $request): Spreadsheet
    {
        $tz = (string) $this->config->get('timezone', 'Asia/Jakarta');
        $q = trim((string) $request->query('q', ''));

        $query = Stb::with(['supplier', 'receiver', 'items.product.unit']);
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('no_stb', 'like', "%{$q}%")
                    ->orWhere('no_do', 'like', "%{$q}%")
                    ->orWhere('no_po', 'like', "%{$q}%");
            });
        }
        if ($supplierId = $request->query('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }
        if ($qc = $request->query('qc_status')) {
            $query->where('qc_status', $qc);
        }
        if ($tanggalDari = $request->query('tanggal_dari')) {
            $query->whereDate('tanggal_terima', '>=', $tanggalDari);
        }
        if ($tanggalSampai = $request->query('tanggal_sampai')) {
            $query->whereDate('tanggal_terima', '<=', $tanggalSampai);
        }

        $stbs = $query->latest('tanggal_terima')->get();

        $headers = [
            'no_stb',
            'no_do',
            'no_po',
            'tanggal_terima',
            'penyalur',
            'sku_barcode',
            'nama_barang',
            'jumlah_atas',
            'satuan_atas',
            'qty_pos',
            'satuan_pos',
            'harga_beli_satuan',
            'kondisi',
            'kode_batch',
            'expired_date',
            'status_qc',
            'penerima',
            'keterangan',
        ];

        $rows = [];
        foreach ($stbs as $stb) {
            $rawMeta = $this->config->get("stb_item_meta_{$stb->id}");
            $metaMap = is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : (is_array($rawMeta) ? $rawMeta : []);
            $tglWib = $stb->tanggal_terima ? $stb->tanggal_terima->setTimezone($tz)->format('Y-m-d H:i') : '';

            foreach ($stb->items as $item) {
                $meta = $metaMap[(string) $item->id] ?? [];
                $product = $item->product;
                $posUnit = $product?->unit?->nama ?? '-';
                $qtyAtas = ! empty($meta['qty_atas']) ? (float) $meta['qty_atas'] : '';
                $satuanAtas = ! empty($meta['satuan_atas']) ? (string) $meta['satuan_atas'] : '';
                $kondisi = $item->kondisi_gas ?: ($meta['kondisi'] ?? ($item->qc_checked ? 'Lolos QC' : 'Baik'));

                $rows[] = [
                    (string) $stb->no_stb,
                    (string) ($stb->no_do ?? ''),
                    (string) ($stb->no_po ?? ''),
                    $tglWib,
                    (string) ($stb->supplier?->nama ?? '-'),
                    (string) ($product?->sku ?? ''),
                    (string) ($product?->nama ?? '-'),
                    $qtyAtas,
                    $satuanAtas,
                    (float) $item->qty_diterima,
                    $posUnit,
                    $item->harga_beli_satuan !== null ? (float) $item->harga_beli_satuan : 0,
                    $kondisi,
                    (string) ($item->kode_batch ?? ''),
                    $item->expired_date ? $item->expired_date->format('Y-m-d') : '',
                    strtoupper((string) $stb->qc_status),
                    (string) ($stb->receiver?->name ?? '-'),
                    (string) ($meta['keterangan'] ?? ($stb->catatan ?? '')),
                ];
            }
        }

        $spreadsheet = new Spreadsheet();
        $this->populateStyledWorksheet(
            sheet: $spreadsheet->getActiveSheet(),
            title: 'Data STB',
            headers: $headers,
            rows: $rows,
            textColumnIndexes: [1, 2, 3, 4, 6, 14, 15],
            mandatoryColumnIndexes: [1, 4, 5, 6, 10],
            currencyColumnIndexes: [12]
        );

        return $spreadsheet;
    }

    /**
     * Build downloadable template_import_stb.xlsx with Sheet 1 (Template) and Sheet 2 (Panduan Pengisian).
     */
    public function buildTemplateSpreadsheet(): Spreadsheet
    {
        $headers = [
            'no_stb',
            'no_do',
            'no_po',
            'tanggal_terima *',
            'penyalur *',
            'sku_barcode *',
            'jumlah_atas',
            'satuan_atas',
            'isi_menengah',
            'satuan_menengah',
            'isi_satuan_pos',
            'qty_pos *',
            'harga_beli_satuan',
            'kondisi',
            'kode_batch',
            'expired_date',
            'keterangan',
        ];

        $sampleSup = Supplier::where('is_active', true)->orderBy('id')->first();
        $sampleSupName = $sampleSup?->nama ?? 'PT. Agrinas Pangan Nusantara';
        $sampleProd1 = Product::with('unit')->where('is_active', true)->where('is_gas_lpg', false)->orderBy('id')->first();
        $sampleProd2 = Product::with('unit')->where('is_active', true)->where('is_gas_lpg', true)->first()
            ?: Product::with('unit')->where('is_active', true)->orderByDesc('id')->first();

        $exampleDate = now('Asia/Jakarta')->format('Y-m-d') . ' 09:30';
        $sku1 = $sampleProd1?->sku ?? 'BRG-CONTOH-01';
        $sku2 = $sampleProd2?->sku ?? 'GAS-3KG-01';

        $exampleRows = [
            [
                'STB-IMPORT-001',
                'DO-2026-001',
                'PO-2026-001',
                $exampleDate,
                $sampleSupName,
                $sku1,
                2,
                'Karton',
                12,
                'Renceng',
                10,
                240,
                1200,
                'Segel Utuh',
                'BCH-IMP-01',
                '2027-08-31',
                'Contoh 3 tingkat: cetak STB 2 Karton, masuk database 240 satuan POS',
            ],
            [
                'STB-IMPORT-001',
                'DO-2026-001',
                'PO-2026-001',
                $exampleDate,
                $sampleSupName,
                $sku2,
                '',
                '',
                '',
                '',
                '',
                20,
                16000,
                ($sampleProd2 && $sampleProd2->is_gas_lpg) ? 'Tabung Isi' : 'Baik',
                '',
                '',
                'Baris dengan no_stb sama otomatis digabung ke 1 dokumen STB',
            ],
        ];

        $spreadsheet = new Spreadsheet();
        $this->populateStyledWorksheet(
            sheet: $spreadsheet->getActiveSheet(),
            title: 'Template Import STB',
            headers: $headers,
            rows: $exampleRows,
            textColumnIndexes: [1, 2, 3, 4, 6, 15, 16],
            mandatoryColumnIndexes: [4, 5, 6, 12],
            currencyColumnIndexes: [13],
            preformatRows: 250
        );

        $guideSheet = $spreadsheet->createSheet();
        $guideRows = [
            ['no_stb', 'Opsional', 'Format Text (@). Isi sama pada beberapa baris barang untuk digabung menjadi 1 STB. Kosongkan untuk auto-generate.', 'STB-IMPORT-001'],
            ['no_do / no_po', 'Opsional', 'Nomor Delivery Order / Purchase Order surat jalan pengirim.', 'DO-2026-001'],
            ['tanggal_terima *', 'WAJIB', 'Tanggal & jam penerimaan WIB format YYYY-MM-DD HH:MM atau YYYY-MM-DD.', $exampleDate],
            ['penyalur *', 'WAJIB', 'Nama atau Kode Penyalur yang sudah terdaftar di Master Penyalur.', $sampleSupName],
            ['sku_barcode *', 'WAJIB', 'SKU atau Barcode produk yang sudah terdaftar di Master Produk.', $sku1],
            ['jumlah_atas & satuan_atas', 'Opsional', 'Kuantitas & satuan kemasan tingkat atas (misal: 2 Karton / Dus / Bal) untuk dicetak di form STB.', '2 / Karton'],
            ['isi_menengah & satuan_menengah', 'Opsional', 'Khusus konversi 3 tingkat (misal: 12 Renceng per Karton). Kosongkan jika konversi 2 tingkat.', '12 / Renceng'],
            ['isi_satuan_pos', 'Opsional', 'Isi satuan jual terkecil POS per kemasan menengah (3 tingkat) atau per satuan atas (2 tingkat).', '10'],
            ['qty_pos *', 'WAJIB*', 'Total kuantitas satuan terkecil POS yang masuk ke DB & antrean QC Droping. Otomatis dihitung jika kolom konversi diisi.', '240'],
            ['harga_beli_satuan', 'Opsional', 'Harga beli per satuan terkecil POS. Kosongkan untuk memakai harga beli dari Master Produk.', '1200'],
            ['kondisi', 'Opsional', 'Untuk non-gas: Baik / Segel Utuh / Kemasan Penyok / Rusak Sebagian. Untuk Gas LPG: Tabung Isi / Tabung Kosong / Tabung Isi Rusak / Tabung Kosong Rusak.', 'Segel Utuh'],
            ['kode_batch & expired_date', 'Opsional', 'Kode batch (opsional) dan tanggal kedaluwarsa format YYYY-MM-DD.', '2027-08-31'],
        ];
        $this->populateStyledWorksheet(
            sheet: $guideSheet,
            title: 'Panduan Pengisian STB',
            headers: ['Nama Kolom', 'Sifat', 'Petunjuk & Aturan', 'Contoh'],
            rows: $guideRows,
            textColumnIndexes: [4],
            mandatoryColumnIndexes: [1, 2]
        );
        $guideSheet->getColumnDimension('C')->setWidth(62);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function writeSpreadsheetToTempFile(Spreadsheet $spreadsheet, string $prefix): string
    {
        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        $path = $dir . '/' . $prefix . '_' . date('Ymd_His') . '_' . Str::random(6) . '.xlsx';

        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    /**
     * Stage 1: Parse uploaded .xlsx STB & validate all rows WITHOUT touching DB.
     */
    public function parseAndValidateUpload(UploadedFile $file, string $mode = 'skip_existing'): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 2) {
            return [
                'mode' => $mode,
                'filename' => $file->getClientOriginalName(),
                'summary' => ['total' => 0, 'valid' => 0, 'stb_count' => 0, 'error' => 0],
                'rows' => [],
            ];
        }

        $headerMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $rawHeader = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col) . '1')->getValue());
            $canonical = $this->normalizeHeader($rawHeader);
            if ($canonical !== null) {
                $headerMap[$col] = $canonical;
            }
        }

        $suppliersByKey = [];
        Supplier::where('is_active', true)->get()->each(function (Supplier $s) use (&$suppliersByKey) {
            $suppliersByKey[strtolower(trim($s->nama))] = $s;
            if ($s->kode) {
                $suppliersByKey[strtolower(trim($s->kode))] = $s;
            }
        });

        $productsByKey = [];
        Product::with('unit')->where('is_active', true)->get()->each(function (Product $p) use (&$productsByKey) {
            if ($p->sku) {
                $productsByKey[strtoupper(trim($p->sku))] = $p;
            }
            if ($p->barcode) {
                $productsByKey[strtoupper(trim($p->barcode))] = $p;
            }
        });

        $existingStbs = Stb::pluck('id', 'no_stb')->mapWithKeys(fn ($id, $no) => [strtoupper(trim((string) $no)) => $id])->all();

        $rows = [];
        $summary = ['total' => 0, 'valid' => 0, 'stb_count' => 0, 'error' => 0];
        $validGroups = [];

        for ($r = 2; $r <= $highestRow; $r++) {
            $raw = [];
            $blank = true;
            foreach ($headerMap as $colIndex => $key) {
                $coord = Coordinate::stringFromColumnIndex($colIndex) . $r;
                $val = $this->extractCellValue($sheet->getCell($coord), $key);
                if ($val !== '') {
                    $blank = false;
                }
                $raw[$key] = $val;
            }
            if ($blank) {
                continue;
            }

            $eval = $this->evaluateRow($r, $raw, $suppliersByKey, $productsByKey, $existingStbs, $mode);
            $summary['total']++;
            if ($eval['status'] === 'valid') {
                $summary['valid']++;
                $validGroups[$eval['group_key']] = true;
            } else {
                $summary['error']++;
            }
            $rows[] = $eval;
        }

        $summary['stb_count'] = count($validGroups);

        return [
            'mode' => $mode,
            'filename' => $file->getClientOriginalName(),
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    /**
     * Stage 2: Persist validated STB groups in a DB transaction + generate audit log .txt.
     */
    public function commitPreview(array $preview, bool $ignoreErrors, User $actor): array
    {
        $rows = $preview['rows'] ?? [];
        $validRows = array_values(array_filter($rows, fn ($r) => ($r['status'] ?? '') === 'valid'));
        $errorRows = array_values(array_filter($rows, fn ($r) => ($r['status'] ?? '') === 'error'));

        if (count($rows) === 0 || count($validRows) === 0) {
            throw new \RuntimeException('Tidak ada baris STB valid yang dapat disimpan.');
        }
        if (count($errorRows) > 0 && ! $ignoreErrors) {
            throw new \RuntimeException('Terdapat '.count($errorRows).' baris error. Centang opsi "Tetap proses hanya baris yang valid" untuk melanjutkan.');
        }

        $grouped = [];
        foreach ($validRows as $r) {
            $grouped[$r['group_key']][] = $r;
        }

        $createdStbs = 0;
        $createdItems = 0;
        $logEntries = [];

        foreach ($errorRows as $er) {
            $logEntries[] = "[BARIS {$er['row_number']}] GAGAL / DILEWATI: {$er['message']}";
        }

        DB::transaction(function () use ($grouped, $actor, &$createdStbs, &$createdItems, &$logEntries) {
            $updatedPresets = json_decode((string) $this->config->get('stb_last_conversions', '[]'), true);
            if (! is_array($updatedPresets)) {
                $updatedPresets = [];
            }

            foreach ($grouped as $itemsGroup) {
                $first = $itemsGroup[0]['payload'];
                $noStb = $first['no_stb'] !== ''
                    ? strtoupper($first['no_stb'])
                    : $this->generateUniqueStbNumber($first['tanggal_terima']);

                while (Stb::where('no_stb', $noStb)->exists()) {
                    $noStb = $this->generateUniqueStbNumber($first['tanggal_terima']);
                }

                $conversionLines = [];
                foreach ($itemsGroup as $row) {
                    $pl = $row['payload'];
                    if ($pl['catatan_konversi'] !== '') {
                        $conversionLines[] = "• {$pl['product_nama']} — {$pl['catatan_konversi']}";
                    }
                    if (! empty($pl['conv_preset'])) {
                        $updatedPresets[(string) $pl['product_id']] = $pl['conv_preset'];
                    }
                }

                $baseCatatan = $first['keterangan_header'] ?? '';
                $finalCatatan = count($conversionLines) > 0
                    ? trim(($baseCatatan !== '' ? $baseCatatan."\n\n" : '')."Rincian Konversi Kemasan:\n".implode("\n", $conversionLines))
                    : ($baseCatatan !== '' ? $baseCatatan : null);

                $stb = Stb::create([
                    'no_stb' => $noStb,
                    'no_do' => $first['no_do'] ?: null,
                    'no_po' => $first['no_po'] ?: null,
                    'tanggal_terima' => $first['tanggal_terima'],
                    'supplier_id' => $first['supplier_id'],
                    'received_by' => $actor->id,
                    'catatan' => $finalCatatan,
                    'photos' => [],
                    'qc_status' => 'pending',
                ]);
                $createdStbs++;

                $itemPrintMeta = [];
                foreach ($itemsGroup as $row) {
                    $pl = $row['payload'];
                    $stbItem = StbItem::create([
                        'stb_id' => $stb->id,
                        'product_id' => $pl['product_id'],
                        'qty_diterima' => $pl['qty_pos'],
                        'harga_beli_satuan' => $pl['harga_beli_satuan'],
                        'expired_date' => $pl['expired_date'] ?: null,
                        'kode_batch' => $pl['kode_batch'] ?: null,
                        'kondisi_gas' => $pl['kondisi_gas'] ?: null,
                    ]);
                    $createdItems++;

                    $itemPrintMeta[(string) $stbItem->id] = [
                        'qty_atas' => $pl['qty_atas'],
                        'satuan_atas' => $pl['satuan_atas'],
                        'spesifikasi' => $pl['spesifikasi'],
                        'kondisi' => $pl['kondisi_display'],
                        'keterangan' => $pl['catatan_konversi'] ?: $pl['keterangan'],
                    ];

                    $logEntries[] = "[BARIS {$row['row_number']}] BERHASIL ({$noStb}): {$pl['product_nama']} → DB POS: {$pl['qty_pos']} {$pl['satuan_pos']}"
                        .($pl['qty_atas'] ? " (Cetak STB: {$pl['qty_atas']} {$pl['satuan_atas']})" : '');
                }

                if (! empty($itemPrintMeta)) {
                    $this->config->set("stb_item_meta_{$stb->id}", $itemPrintMeta, 'json', 'stb');
                }
            }

            if (! empty($updatedPresets)) {
                $this->config->set('stb_last_conversions', $updatedPresets, 'json', 'stb');
            }
        });

        $skipped = count($errorRows);
        $logFilename = $this->writeLogFile((string) ($preview['filename'] ?? 'import_stb.xlsx'), $actor, count($rows), $createdStbs, $createdItems, $skipped, $logEntries);

        return [
            'created_stbs' => $createdStbs,
            'created_items' => $createdItems,
            'skipped' => $skipped,
            'log_filename' => $logFilename,
            'log_url' => route('stb.import.log', ['filename' => $logFilename]),
        ];
    }

    // =========================================================================
    // ROW EVALUATION
    // =========================================================================

    private function evaluateRow(int $rowNumber, array $raw, array $suppliersByKey, array $productsByKey, array $existingStbs, string $mode): array
    {
        $errors = [];

        $noStb = strtoupper(trim((string) ($raw['no_stb'] ?? '')));
        $noDo = trim((string) ($raw['no_do'] ?? ''));
        $noPo = trim((string) ($raw['no_po'] ?? ''));
        $tglRaw = trim((string) ($raw['tanggal_terima'] ?? ''));
        $penyalurRaw = trim((string) ($raw['penyalur'] ?? ''));
        $skuRaw = strtoupper(trim((string) ($raw['sku_barcode'] ?? '')));

        $qtyAtasRaw = trim((string) ($raw['jumlah_atas'] ?? ''));
        $satuanAtas = trim((string) ($raw['satuan_atas'] ?? ''));
        $isiMenengahRaw = trim((string) ($raw['isi_menengah'] ?? ''));
        $satuanMenengah = trim((string) ($raw['satuan_menengah'] ?? ''));
        $isiKecilRaw = trim((string) ($raw['isi_satuan_pos'] ?? ''));
        $qtyPosRaw = trim((string) ($raw['qty_pos'] ?? ''));

        $hargaBeliRaw = trim((string) ($raw['harga_beli_satuan'] ?? ''));
        $kondisiRaw = trim((string) ($raw['kondisi'] ?? ''));
        $kodeBatch = strtoupper(trim((string) ($raw['kode_batch'] ?? '')));
        $expRaw = trim((string) ($raw['expired_date'] ?? ''));
        $ket = trim((string) ($raw['keterangan'] ?? ''));

        if ($noStb !== '' && $mode === 'skip_existing' && isset($existingStbs[$noStb])) {
            $errors[] = "No. STB \"{$noStb}\" sudah ada di database";
        }

        $tanggalIso = $this->parseDateTimeString($tglRaw);
        if ($tglRaw === '' || $tanggalIso === null) {
            $errors[] = 'Tanggal Terima wajib format YYYY-MM-DD HH:MM atau YYYY-MM-DD';
        }

        $supplier = $suppliersByKey[strtolower($penyalurRaw)] ?? null;
        if ($penyalurRaw === '' || ! $supplier) {
            $errors[] = "Penyalur \"{$penyalurRaw}\" tidak ditemukan di Master Penyalur";
        }

        $product = $productsByKey[$skuRaw] ?? null;
        if ($skuRaw === '' || ! $product) {
            $errors[] = "Produk SKU/Barcode \"{$skuRaw}\" tidak ditemukan di Master Produk";
        }

        // Hitung & validasi konversi bertingkat vs Qty POS
        $qtyAtas = $qtyAtasRaw !== '' ? $this->parseNumeric($qtyAtasRaw) : null;
        $isiMenengah = $isiMenengahRaw !== '' ? $this->parseNumeric($isiMenengahRaw) : null;
        $isiKecil = $isiKecilRaw !== '' ? $this->parseNumeric($isiKecilRaw) : null;
        $qtyPos = $qtyPosRaw !== '' ? $this->parseNumeric($qtyPosRaw) : null;

        $posUnit = $product?->unit?->nama ?? 'Pcs';
        $catatanKonversi = '';
        $spesifikasi = trim((string) ($product?->keterangan_kemasan ?: ($product?->ukuran_gas ?: '')));
        $convPreset = null;

        if ($qtyAtas !== null && $qtyAtas > 0 && $isiKecil !== null && $isiKecil > 0) {
            $uBesar = $satuanAtas !== '' ? $satuanAtas : 'Karton';
            if ($isiMenengah !== null && $isiMenengah > 0) {
                $uMen = $satuanMenengah !== '' ? $satuanMenengah : 'Renceng';
                $calcPos = round($qtyAtas * $isiMenengah * $isiKecil, 2);
                $catatanKonversi = "Konversi: {$this->fmt($qtyAtas)} {$uBesar} × {$this->fmt($isiMenengah)} {$uMen} × {$this->fmt($isiKecil)} {$posUnit} = {$this->fmt($calcPos)} {$posUnit}";
                $ratioTxt = "Isi {$this->fmt($isiMenengah)} {$uMen} × {$this->fmt($isiKecil)} {$posUnit}";
                $convPreset = [
                    'level' => 3,
                    'unit_besar' => $uBesar,
                    'isi_menengah' => $isiMenengah,
                    'unit_menengah' => $uMen,
                    'isi_kecil' => $isiKecil,
                ];
            } else {
                $calcPos = round($qtyAtas * $isiKecil, 2);
                $catatanKonversi = "Konversi: {$this->fmt($qtyAtas)} {$uBesar} × {$this->fmt($isiKecil)} {$posUnit} = {$this->fmt($calcPos)} {$posUnit}";
                $ratioTxt = "Isi {$this->fmt($isiKecil)} {$posUnit}/{$uBesar}";
                $convPreset = [
                    'level' => 2,
                    'unit_besar' => $uBesar,
                    'isi_kecil' => $isiKecil,
                ];
            }

            $spesifikasi = $spesifikasi !== '' ? "{$spesifikasi} ({$ratioTxt})" : $ratioTxt;

            if ($qtyPos !== null && abs($qtyPos - $calcPos) > 0.01) {
                $errors[] = "Qty POS ({$qtyPos}) tidak sesuai hasil konversi ({$calcPos})";
            } else {
                $qtyPos = $calcPos;
            }
        } elseif ($qtyPos === null || $qtyPos <= 0) {
            $errors[] = 'Qty POS wajib > 0 (atau lengkapi kolom konversi kemasan)';
        }

        $hargaBeli = $hargaBeliRaw !== '' ? $this->parseNumeric($hargaBeliRaw) : ($product?->harga_beli !== null ? (float) $product->harga_beli : 0.0);
        if ($hargaBeliRaw !== '' && ($hargaBeli === null || $hargaBeli < 0)) {
            $errors[] = 'Harga Beli harus angka >= 0';
        }

        $expDate = null;
        if ($expRaw !== '' && $expRaw !== '-') {
            $expDate = $this->parseDateOnly($expRaw);
            if ($expDate === null) {
                $errors[] = "Expired Date \"{$expRaw}\" tidak valid (gunakan YYYY-MM-DD)";
            }
        }

        $allowedGas = ['Tabung Isi', 'Tabung Kosong', 'Tabung Isi Rusak', 'Tabung Kosong Rusak'];
        $kondisiGas = null;
        $kondisiDisplay = $kondisiRaw !== '' ? $kondisiRaw : 'Baik';
        if ($product && $product->is_gas_lpg) {
            $kondisiGas = in_array($kondisiRaw, $allowedGas, true) ? $kondisiRaw : 'Tabung Isi';
            $kondisiDisplay = $kondisiGas;
        }

        $status = count($errors) > 0 ? 'error' : 'valid';
        $groupKey = $noStb !== ''
            ? 'STB:'.$noStb
            : 'AUTO:'.($tanggalIso ? substr($tanggalIso, 0, 10) : '0').'|'.($supplier?->id ?? 0).'|'.$noDo;

        return [
            'row_number' => $rowNumber,
            'status' => $status,
            'message' => $status === 'valid'
                ? ($qtyAtas ? "Siap masuk ({$this->fmt($qtyAtas)} {$satuanAtas} → {$this->fmt($qtyPos)} {$posUnit})" : "Siap masuk ({$this->fmt($qtyPos)} {$posUnit})")
                : implode('; ', $errors),
            'group_key' => $groupKey,
            'display' => [
                'no_stb' => $noStb !== '' ? $noStb : '(Auto)',
                'tanggal' => $tanggalIso ?: ($tglRaw ?: '-'),
                'penyalur' => $supplier?->nama ?? ($penyalurRaw ?: '-'),
                'produk' => $product ? "{$product->nama} ({$product->sku})" : ($skuRaw ?: '-'),
                'kemasan_atas' => ($qtyAtas && $satuanAtas) ? "{$this->fmt($qtyAtas)} {$satuanAtas}" : '-',
                'qty_pos' => $qtyPos !== null ? "{$this->fmt($qtyPos)} {$posUnit}" : '-',
                'kondisi' => $kondisiDisplay,
            ],
            'payload' => [
                'no_stb' => $noStb,
                'no_do' => $noDo,
                'no_po' => $noPo,
                'tanggal_terima' => $tanggalIso,
                'supplier_id' => $supplier?->id,
                'product_id' => $product?->id,
                'product_nama' => $product?->nama ?? '',
                'satuan_pos' => $posUnit,
                'qty_pos' => $qtyPos ?? 0,
                'qty_atas' => ($qtyAtas && $qtyAtas > 0 && $satuanAtas !== '') ? $qtyAtas : null,
                'satuan_atas' => ($qtyAtas && $qtyAtas > 0 && $satuanAtas !== '') ? $satuanAtas : null,
                'spesifikasi' => $spesifikasi,
                'harga_beli_satuan' => $hargaBeli ?? 0,
                'kondisi_gas' => $kondisiGas,
                'kondisi_display' => $kondisiDisplay,
                'kode_batch' => $kodeBatch,
                'expired_date' => $expDate,
                'catatan_konversi' => $catatanKonversi !== '' ? $catatanKonversi : $ket,
                'conv_preset' => $convPreset,
                'keterangan' => $ket,
                'keterangan_header' => $catatanKonversi === '' ? $ket : '',
            ],
        ];
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    private function populateStyledWorksheet($sheet, string $title, array $headers, array $rows, array $textColumnIndexes = [], array $mandatoryColumnIndexes = [], array $currencyColumnIndexes = [], int $preformatRows = 0): void
    {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $colCount = count($headers);

        foreach ($headers as $idx => $heading) {
            $colNum = $idx + 1;
            $coord = Coordinate::stringFromColumnIndex($colNum).'1';
            $sheet->setCellValue($coord, $heading);
            $isMandatory = in_array($colNum, $mandatoryColumnIndexes, true) || str_contains($heading, '*');
            $sheet->getStyle($coord)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $isMandatory ? '134E5E' : '334155']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
        }
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->freezePane('A2');

        $rowNum = 2;
        foreach ($rows as $rowValues) {
            foreach ($rowValues as $idx => $val) {
                $colNum = $idx + 1;
                $coord = Coordinate::stringFromColumnIndex($colNum).$rowNum;
                if (in_array($colNum, $textColumnIndexes, true)) {
                    $sheet->setCellValueExplicit($coord, (string) ($val ?? ''), DataType::TYPE_STRING);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                } else {
                    $sheet->setCellValue($coord, $val);
                    if (in_array($colNum, $currencyColumnIndexes, true) && is_numeric($val)) {
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
                    }
                }
                $sheet->getStyle($coord)->applyFromArray([
                    'font' => ['size' => 10],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
                ]);
            }
            $rowNum++;
        }

        if ($preformatRows > $rowNum) {
            foreach ($textColumnIndexes as $colNum) {
                $colLetter = Coordinate::stringFromColumnIndex($colNum);
                $sheet->getStyle("{$colLetter}2:{$colLetter}{$preformatRows}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
        }

        for ($col = 1; $col <= $colCount; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $sheet->calculateColumnWidths();
        for ($col = 1; $col <= $colCount; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $w = $sheet->getColumnDimension($colLetter)->getWidth();
            $sheet->getColumnDimension($colLetter)->setAutoSize(false);
            $sheet->getColumnDimension($colLetter)->setWidth(max(13, min(40, ($w > 0 ? $w + 3 : 16))));
        }

        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setAutoFilter("A1:{$lastCol}1");
    }

    private function normalizeHeader(string $rawHeader): ?string
    {
        $clean = strtolower(trim($rawHeader));
        $clean = str_replace(['*', '(', ')'], '', $clean);
        $clean = trim((string) preg_replace('/[^a-z0-9]+/', '_', $clean), '_');

        return match ($clean) {
            'no_stb' => 'no_stb',
            'no_do', 'do' => 'no_do',
            'no_po', 'po' => 'no_po',
            'tanggal_terima', 'tanggal', 'waktu_terima' => 'tanggal_terima',
            'penyalur', 'pengirim', 'pengirim_barang', 'supplier' => 'penyalur',
            'sku_barcode', 'sku', 'barcode', 'kode_barang' => 'sku_barcode',
            'jumlah_atas', 'qty_atas', 'jumlah_kemasan' => 'jumlah_atas',
            'satuan_atas', 'satuan_besar' => 'satuan_atas',
            'isi_menengah' => 'isi_menengah',
            'satuan_menengah' => 'satuan_menengah',
            'isi_satuan_pos', 'isi_kecil' => 'isi_satuan_pos',
            'qty_pos', 'qty', 'qty_diterima', 'jumlah_pos' => 'qty_pos',
            'harga_beli_satuan', 'harga_beli' => 'harga_beli_satuan',
            'kondisi', 'kondisi_gas', 'kondisi_barang' => 'kondisi',
            'kode_batch', 'batch' => 'kode_batch',
            'expired_date', 'tanggal_kedaluwarsa', 'expired' => 'expired_date',
            'keterangan', 'catatan' => 'keterangan',
            default => null,
        };
    }

    private function extractCellValue($cell, string $key): string
    {
        $raw = $cell->getValue();
        if ($raw === null) {
            return '';
        }

        if (in_array($key, ['tanggal_terima', 'expired_date'], true) && is_numeric($raw) && ExcelDate::isDateTime($cell)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $raw)->format($key === 'tanggal_terima' ? 'Y-m-d H:i' : 'Y-m-d');
            } catch (\Throwable) {
            }
        }

        if ($cell->getDataType() === DataType::TYPE_NUMERIC && is_numeric($raw)) {
            if (in_array($key, ['no_stb', 'no_do', 'no_po', 'sku_barcode', 'kode_batch'], true)) {
                return sprintf('%.0f', (float) $raw);
            }
            return (float) $raw == (int) $raw ? (string) (int) $raw : rtrim(rtrim(number_format((float) $raw, 2, '.', ''), '0'), '.');
        }

        $str = trim((string) $raw);
        if (str_starts_with($str, "'")) {
            $str = ltrim($str, "'");
        }

        return trim($str);
    }

    private function parseNumeric(string $raw): ?float
    {
        if ($raw === '') {
            return null;
        }
        $clean = str_replace(' ', '', preg_replace('/rp\.?\s*/i', '', trim($raw)));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }

    private function parseDateTimeString(string $raw): ?string
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'd/m/Y H:i', 'd-m-Y H:i', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $raw);
                if ($dt) {
                    return strlen($raw) <= 10 ? $dt->format('Y-m-d 09:00:00') : $dt->format('Y-m-d H:i:s');
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function parseDateOnly(string $raw): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $raw);
                if ($dt && $dt->format($fmt) === $raw) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function generateUniqueStbNumber(string $tanggalIso): string
    {
        $prefix = kdkmp_setting('prefix_stb', 'STB-');
        $datePart = Carbon::parse($tanggalIso)->format('Ymd');
        $count = Stb::whereDate('created_at', now()->toDateString())->count() + 1;

        return $prefix.$datePart.'-'.str_pad((string) $count, 3, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(2));
    }

    private function fmt(float|int $val): string
    {
        return rtrim(rtrim(number_format((float) $val, 2, ',', '.'), '0'), ',');
    }

    private function writeLogFile(string $sourceFilename, User $actor, int $totalRows, int $stbs, int $items, int $skipped, array $entries): string
    {
        $dir = MasterExcelService::logDirectory();
        File::ensureDirectoryExists($dir);

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');
        $filename = "import_stb_{$timestamp}_".Str::lower(Str::random(4)).'.txt';

        $lines = [
            '======================================================================',
            'LAPORAN HASIL IMPORT EXCEL KDKMP - SURAT TERIMA BARANG (STB)',
            '======================================================================',
            'Waktu Eksekusi   : '.now('Asia/Jakarta')->format('d-m-Y H:i:s').' WIB',
            'Nama File Sumber : '.$sourceFilename,
            'Petugas / User   : '.$actor->name.' ('.$actor->email.')',
            'Total Baris      : '.$totalRows,
            'STB Dibuat       : '.$stbs,
            'Total Item Masuk : '.$items,
            'Gagal / Dilewati : '.$skipped,
            '----------------------------------------------------------------------',
            'RINCIAN PER BARIS:',
            ...$entries,
            '======================================================================',
        ];

        File::put($dir.'/'.$filename, implode(PHP_EOL, $lines).PHP_EOL);

        return $filename;
    }
}
