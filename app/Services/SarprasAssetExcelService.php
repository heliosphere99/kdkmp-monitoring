<?php

namespace App\Services;

use App\Models\SarprasAsset;
use App\Models\SarprasCategory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SarprasAssetExcelService
{
    public const HEADERS = [
        'kode_aset',
        'nama_aset',
        'kategori',
        'qty',
        'merk_tipe',
        'nomor_seri_atau_plat',
        'lokasi_penempatan',
        'penanggung_jawab',
        'sumber_perolehan',
        'kondisi_saat_ini',
        'catatan',
    ];

    /**
     * 70 Sub-Item Resmi Checklist Verifikasi dan Validasi Aset KDKMP (SIMKOPDES).
     * Setiap entry: [nama_aset, qty, kategori_sarpras, kelompok_verval]
     *
     * @var array<int, array{0: string, 1: int, 2: string, 3: string}>
     */
    public const KEMENKOP_70_ITEMS = [
        // 1. Kendaraan (3)
        ['Truk 6 ban bak kayu/besi', 1, 'Kendaraan', 'Kendaraan'],
        ['Kendaraan pick-up 4WD (4x4)', 1, 'Kendaraan', 'Kendaraan'],
        ['Motor bak roda 3', 2, 'Kendaraan', 'Kendaraan'],

        // 2. 1 Set Mesin Kasir (9)
        ['POS (Point of Sales)', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['Cash Drawer', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['Gun Scanner', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['Finger Print', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['Printer Receipt', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['Printer Barcode', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['EDC', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['WiFi Router/Modem', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],
        ['UPS', 1, 'Elektronik/IT', '1 Set Mesin Kasir'],

        // 3. 1 Set CCTV (17)
        ['IP Camera Indoor', 4, 'Elektronik/IT', '1 Set CCTV'],
        ['IP Camera Outdoor', 4, 'Elektronik/IT', '1 Set CCTV'],
        ['NVR 8 Channel', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['POE Switch 10 Port', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['HDD Minimal 2 TB', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Kabel LAN Cat 6', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['LED Display 19 Inch', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Wallmount Rack Server 4U', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Connector RJ45 Belden Cat 5', 20, 'Elektronik/IT', '1 Set CCTV'],
        ['Stop Kontak 6 Slot', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Pipa PVC 20 mm', 35, 'Elektronik/IT', '1 Set CCTV'],
        ['Sok Pipa', 35, 'Elektronik/IT', '1 Set CCTV'],
        ['Kabel Duct 40 x 25 mm', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Kabel Ties 20 cm', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Isolasi Listrik', 2, 'Elektronik/IT', '1 Set CCTV'],
        ['Kabel HDMI 1,5 m', 1, 'Elektronik/IT', '1 Set CCTV'],
        ['Double Tape 3M', 1, 'Elektronik/IT', '1 Set CCTV'],

        // 4. Konektivitas & Software (2)
        ['Internet', 24, 'Elektronik/IT', 'Konektivitas & Software'],
        ['Perangkat Lunak Kasir (Software KDKMP)', 1, 'Elektronik/IT', 'Konektivitas & Software'],

        // 5. Air Conditioner (2)
        ['AC 2 PK', 3, 'Pendingin', 'Air Conditioner'],
        ['AC 1 PK', 2, 'Pendingin', 'Air Conditioner'],

        // 6. Furniture Gerai (4)
        ['Meja Koperasi Simpan Pinjam', 1, 'Furnitur', 'Furniture Gerai'],
        ['Laci Dorong (Furniture Gerai)', 1, 'Furnitur', 'Furniture Gerai'],
        ['Rak Etalase', 1, 'Furnitur', 'Furniture Gerai'],
        ['Meja Kasir', 1, 'Furnitur', 'Furniture Gerai'],

        // 7. Apotek (1)
        ['Lemari Display Apotek', 2, 'Furnitur', 'Apotek'],

        // 8. Perlengkapan Klinik (5)
        ['Meja Administrasi Klinik', 1, 'Furnitur', 'Perlengkapan Klinik'],
        ['Laci Dorong (Klinik)', 1, 'Furnitur', 'Perlengkapan Klinik'],
        ['Kursi', 10, 'Furnitur', 'Perlengkapan Klinik'],
        ['Meja Dokter', 1, 'Furnitur', 'Perlengkapan Klinik'],
        ['Tempat Tidur Periksa Pasien', 1, 'Furnitur', 'Perlengkapan Klinik'],

        // 9. Perlengkapan Rak Gerai (3)
        ['Rak Display Single/Wall/Pinggir 90x40x180 cm', 11, 'Furnitur', 'Perlengkapan Rak Gerai'],
        ['Rak Display Double/Island/Tengah 90x80x150 cm', 24, 'Furnitur', 'Perlengkapan Rak Gerai'],
        ['Rak Display End 80x40x150 cm', 6, 'Furnitur', 'Perlengkapan Rak Gerai'],

        // 10. APAR (2)
        ['APAR 3 kg', 2, 'Bangunan/Instalasi', 'APAR'],
        ['APAR 9 kg', 2, 'Bangunan/Instalasi', 'APAR'],

        // 11. Keranjang Belanja (2)
        ['Keranjang Tarik', 20, 'Lainnya', 'Keranjang Belanja'],
        ['Keranjang Jinjing', 20, 'Lainnya', 'Keranjang Belanja'],

        // 12. Seragam KDKMP (2)
        ['Kemeja', 18, 'Lainnya', 'Seragam KDKMP'],
        ['Kaos Polo', 36, 'Lainnya', 'Seragam KDKMP'],

        // 13. Perlengkapan Lain (5)
        ['Pallet', 25, 'Lainnya', 'Perlengkapan Lain'],
        ['Printer', 1, 'Elektronik/IT', 'Perlengkapan Lain'],
        ['Brankas', 1, 'Furnitur', 'Perlengkapan Lain'],
        ['Genset', 1, 'Bangunan/Instalasi', 'Perlengkapan Lain'],
        ['Loker Lemari', 1, 'Furnitur', 'Perlengkapan Lain'],

        // 14. ATK (3)
        ['Stempel', 1, 'Lainnya', 'ATK'],
        ['Struk', 20, 'Lainnya', 'ATK'],
        ['Thermal Label', 5, 'Lainnya', 'ATK'],

        // 15. Alat Kebersihan (3)
        ['Tempat Sampah Besar', 2, 'Lainnya', 'Alat Kebersihan'],
        ['Alat Pel dan Ember', 2, 'Lainnya', 'Alat Kebersihan'],
        ['Sapu Lantai dan Pengki', 2, 'Lainnya', 'Alat Kebersihan'],

        // 16. Komputer (1)
        ['PC All in One Intel, RAM 8 GB, SSD 512 GB', 1, 'Elektronik/IT', 'Komputer'],

        // 17. Beverages & Frozen Foods (2)
        ['Chiller 1 Pintu', 2, 'Pendingin', 'Beverages & Frozen Foods'],
        ['Chest Freezer Kapasitas sekitar 680 Liter', 2, 'Pendingin', 'Beverages & Frozen Foods'],

        // 18. Ventilasi (2)
        ['Kipas Plafon', 1, 'Pendingin', 'Ventilasi'],
        ['Exhaust Fan', 2, 'Pendingin', 'Ventilasi'],

        // 19. Keamanan & Kehadiran (2)
        ['Alarm Toko', 1, 'Elektronik/IT', 'Keamanan & Kehadiran'],
        ['Mesin Absensi', 1, 'Elektronik/IT', 'Keamanan & Kehadiran'],
    ];

    public function __construct(private DynamicConfigService $configService) {}

    public function writeSpreadsheetToTempFile(Spreadsheet $spreadsheet, string $prefix): string
    {
        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        $path = $dir.'/'.$prefix.'_'.date('Ymd_His').'_'.Str::random(6).'.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);

        return $path;
    }

    public function buildExportSpreadsheet(Request $request): Spreadsheet
    {
        $query = SarprasAsset::with('category');
        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('kode_aset', 'like', "%{$q}%")
                    ->orWhere('nama_aset', 'like', "%{$q}%")
                    ->orWhere('merk_tipe', 'like', "%{$q}%")
                    ->orWhere('nomor_seri_atau_plat', 'like', "%{$q}%")
                    ->orWhere('lokasi_penempatan', 'like', "%{$q}%");
            });
        }
        if ($catId = $request->query('category_id')) {
            $query->where('category_id', $catId);
        }
        if ($kondisi = $request->query('kondisi')) {
            $query->where('kondisi_saat_ini', $kondisi);
        }
        if ($sumber = $request->query('sumber')) {
            $query->where('sumber_perolehan', $sumber);
        }

        $assets = $query->orderBy('kode_aset')->get();
        $rows = [];
        foreach ($assets as $a) {
            $rows[] = [
                (string) $a->kode_aset,
                (string) $a->nama_aset,
                (string) ($a->category?->nama ?? 'Lainnya'),
                (int) max(1, (int) $a->qty),
                (string) ($a->merk_tipe ?? ''),
                $a->category?->is_vehicle
                    ? implode('; ', $a->effectivePlates())
                    : (string) ($a->nomor_seri_atau_plat ?? ''),
                (string) ($a->lokasi_penempatan ?? ''),
                (string) ($a->penanggung_jawab ?? ''),
                (string) ($a->sumber_perolehan ?: 'Agrinas'),
                (string) ($a->kondisi_saat_ini ?: 'Baik'),
                (string) ($a->catatan ?? ''),
            ];
        }

        return $this->createAssetWorkbook('Data Aset SARPRAS', $rows, true);
    }

    public function buildBlankTemplateSpreadsheet(): Spreadsheet
    {
        $sampleRows = [
            [
                '',
                'Contoh: Rak Display Double',
                'Furnitur',
                4,
                'Gondola Steel 150cm',
                '',
                'Area Tengah Gerai',
                'Manajer Gerai',
                'Agrinas',
                'Baik',
                'Hapus baris contoh ini sebelum import jika tidak dipakai',
            ],
        ];

        return $this->createAssetWorkbook('Template Aset SARPRAS', $sampleRows, true);
    }

    public function buildKemenkop70TemplateSpreadsheet(): Spreadsheet
    {
        $rows = [];
        foreach (self::KEMENKOP_70_ITEMS as [$name, $qty, $category, $group]) {
            $rows[] = [
                '',
                $name,
                $category,
                $qty,
                '',
                '',
                '',
                '',
                'Agrinas',
                'Baik',
                "Verval Kemenkop — {$group}",
            ];
        }

        return $this->createAssetWorkbook('Verval Kemenkop 70 Sub-Item', $rows, true);
    }

    /**
     * Parse & validate uploaded XLSX WITHOUT mutating DB.
     *
     * @return array<string, mixed>
     */
    public function parseAndValidateUpload(UploadedFile $file): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 1) {
            throw new \RuntimeException('File Excel kosong (tidak ditemukan baris header pada Baris 1).');
        }

        $headerMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $rawHeader = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col).'1')->getValue());
            $canonical = $this->normalizeHeaderName($rawHeader);
            if ($canonical !== null && ! in_array($canonical, $headerMap, true)) {
                $headerMap[$col] = $canonical;
            }
        }

        $presentFields = array_values($headerMap);
        if (! in_array('nama_aset', $presentFields, true) || ! in_array('qty', $presentFields, true)) {
            throw new \RuntimeException('Header wajib `nama_aset` dan `qty` harus ada di Baris 1 sheet pertama.');
        }

        if ($highestRow < 2) {
            return [
                'filename' => $file->getClientOriginalName(),
                'summary' => ['total' => 0, 'new' => 0, 'update' => 0, 'error' => 0],
                'rows' => [],
            ];
        }

        // Preload DB assets & categories
        $byCode = [];
        $byName = [];
        foreach (SarprasAsset::with('category')->get() as $asset) {
            $codeKey = strtoupper(trim((string) $asset->kode_aset));
            $nameKey = mb_strtolower(trim((string) $asset->nama_aset));
            if ($codeKey !== '') {
                $byCode[$codeKey] = $asset;
            }
            if ($nameKey !== '' && ! isset($byName[$nameKey])) {
                $byName[$nameKey] = $asset;
            }
        }

        $categoriesByLower = [];
        foreach (SarprasCategory::all() as $cat) {
            $categoriesByLower[mb_strtolower(trim($cat->nama))] = $cat;
        }
        $defaultCategory = $categoriesByLower['lainnya'] ?? null;

        $seenCodes = [];
        $seenNames = [];
        $rows = [];
        $summary = ['total' => 0, 'new' => 0, 'update' => 0, 'error' => 0];

        for ($r = 2; $r <= $highestRow; $r++) {
            $raw = [];
            $isCompletelyBlank = true;
            foreach ($headerMap as $colIndex => $fieldKey) {
                $coord = Coordinate::stringFromColumnIndex($colIndex).$r;
                $val = $this->readCellAsTrimmedString($sheet->getCell($coord));
                if ($val !== '') {
                    $isCompletelyBlank = false;
                }
                $raw[$fieldKey] = $val;
            }

            if ($isCompletelyBlank) {
                continue;
            }

            $evaluated = $this->evaluateRow(
                rowNumber: $r,
                raw: $raw,
                byCode: $byCode,
                byName: $byName,
                categoriesByLower: $categoriesByLower,
                defaultCategoryName: $defaultCategory?->nama ?? 'Lainnya',
                seenCodes: $seenCodes,
                seenNames: $seenNames
            );

            $summary['total']++;
            if ($evaluated['status'] === 'new') {
                $summary['new']++;
            } elseif ($evaluated['status'] === 'update') {
                $summary['update']++;
            } else {
                $summary['error']++;
            }

            $rows[] = $evaluated;
        }

        return [
            'filename' => $file->getClientOriginalName(),
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    /**
     * Persist validated preview rows inside a DB transaction and generate .txt audit log.
     *
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    public function commitPreview(array $preview, bool $skipErrors, User $actor): array
    {
        $rows = $preview['rows'] ?? [];
        if (count($rows) === 0) {
            throw new \RuntimeException('Tidak ada baris data yang dapat diproses.');
        }

        $validRows = array_values(array_filter($rows, fn ($r) => in_array($r['status'], ['new', 'update'], true)));
        $errorRows = array_values(array_filter($rows, fn ($r) => $r['status'] === 'error'));

        if (count($validRows) === 0) {
            throw new \RuntimeException('Seluruh baris berstatus Error. Perbaiki file Excel terlebih dahulu.');
        }
        if (count($errorRows) > 0 && ! $skipErrors) {
            throw new \RuntimeException('Terdapat '.count($errorRows).' baris error. Centang opsi lewati baris error atau perbaiki file Excel.');
        }

        $inserted = 0;
        $updated = 0;
        $logEntries = [];

        DB::transaction(function () use ($rows, $actor, &$inserted, &$updated, &$logEntries) {
            $categoryCache = [];
            foreach (SarprasCategory::all() as $cat) {
                $categoryCache[mb_strtolower(trim($cat->nama))] = $cat->id;
            }
            $defaultCategoryId = $categoryCache['lainnya']
                ?? SarprasCategory::firstOrCreate(['nama' => 'Lainnya'], ['is_vehicle' => false, 'is_active' => true])->id;

            $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
            $year = now($tz)->format('Y');
            $prefix = "SRP-{$year}-";
            $seq = SarprasAsset::where('kode_aset', 'like', $prefix.'%')->count() + 1;

            $generateCode = function () use ($prefix, &$seq): string {
                do {
                    $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                    $seq++;
                } while (SarprasAsset::where('kode_aset', $candidate)->exists());

                return $candidate;
            };

            foreach ($rows as $row) {
                $excelRow = (int) $row['row_number'];

                if ($row['status'] === 'error') {
                    $logEntries[] = sprintf(
                        '[BARIS %d] %s | %s | Qty: %s | STATUS: ERROR | Alasan: %s',
                        $excelRow,
                        $row['kode_aset'] ?: '-',
                        $row['nama_aset'] ?: '-',
                        $row['qty_raw'] !== '' ? $row['qty_raw'] : '-',
                        $row['message']
                    );
                    continue;
                }

                $qty = max(1, (int) $row['qty']);
                $tipeAset = $qty > 1 ? 'massal' : 'unit';

                if ($row['status'] === 'new') {
                    $catKey = mb_strtolower(trim((string) ($row['kategori'] ?? '')));
                    $categoryId = $categoryCache[$catKey] ?? $defaultCategoryId;
                    $isVehicleCat = (bool) SarprasCategory::where('id', $categoryId)->value('is_vehicle');
                    $rawSerial = trim((string) ($row['nomor_seri_atau_plat'] ?? ''));
                    $platList = null;
                    $serialNormalized = $rawSerial !== '' ? $rawSerial : null;
                    if ($isVehicleCat && $rawSerial !== '') {
                        $parts = array_values(array_filter(array_map(
                            fn ($p) => SarprasAsset::normalizePlate($p),
                            preg_split('/[;,]+/', $rawSerial) ?: [$rawSerial]
                        )));
                        if ($parts !== []) {
                            $platList = array_slice($parts, 0, max(1, $qty));
                            $serialNormalized = \Illuminate\Support\Str::limit(implode(', ', $platList), 100, '');
                        }
                    }

                    $kode = trim((string) ($row['kode_aset'] ?? '')) !== ''
                        ? strtoupper(trim((string) $row['kode_aset']))
                        : $generateCode();

                    // Pastikan tidak bentrok bila user memasukkan kode manual yang ter-generate barusan
                    if (SarprasAsset::where('kode_aset', $kode)->exists()) {
                        $kode = $generateCode();
                    }

                    $asset = SarprasAsset::create([
                        'kode_aset' => $kode,
                        'category_id' => $categoryId,
                        'nama_aset' => $row['nama_aset'],
                        'tipe_aset' => $tipeAset,
                        'qty' => $qty,
                        'merk_tipe' => ($row['merk_tipe'] ?? '') !== '' ? $row['merk_tipe'] : null,
                        'nomor_seri_atau_plat' => $serialNormalized,
                        'plat_nomor_list' => $platList,
                        'lokasi_penempatan' => ($row['lokasi_penempatan'] ?? '') !== '' ? $row['lokasi_penempatan'] : null,
                        'penanggung_jawab' => ($row['penanggung_jawab'] ?? '') !== '' ? $row['penanggung_jawab'] : $actor->name,
                        'sumber_perolehan' => $row['sumber_perolehan'] ?: 'Agrinas',
                        'kondisi_saat_ini' => $row['kondisi_saat_ini'] ?: 'Baik',
                        'photos' => [],
                        'catatan' => ($row['catatan'] ?? '') !== '' ? $row['catatan'] : null,
                        'created_by' => $actor->id,
                    ]);

                    $inserted++;
                    $logEntries[] = sprintf(
                        '[BARIS %d] %s | %s | Qty: %d | STATUS: BARU | Kategori: %s',
                        $excelRow,
                        $asset->kode_aset,
                        $asset->nama_aset,
                        $asset->qty,
                        $row['kategori_resolved']
                    );
                } else {
                    /** @var SarprasAsset $asset */
                    $asset = SarprasAsset::findOrFail((int) $row['existing_id']);

                    // Update qty & kolom opsional yang TERISI saja (tanpa menghapus photos maupun incidents)
                    $updates = [
                        'qty' => $qty,
                        'tipe_aset' => $tipeAset,
                        'nama_aset' => $row['nama_aset'],
                    ];

                    if (($row['kategori_matched'] ?? false) && ($row['kategori'] ?? '') !== '') {
                        $catKey = mb_strtolower(trim((string) $row['kategori']));
                        if (isset($categoryCache[$catKey])) {
                            $updates['category_id'] = $categoryCache[$catKey];
                        }
                    }
                    if (($row['merk_tipe'] ?? '') !== '') {
                        $updates['merk_tipe'] = $row['merk_tipe'];
                    }
                    if (($row['nomor_seri_atau_plat'] ?? '') !== '') {
                        $targetCatId = $updates['category_id'] ?? $asset->category_id;
                        $isVehicleCat = (bool) SarprasCategory::where('id', $targetCatId)->value('is_vehicle');
                        if ($isVehicleCat) {
                            $parts = array_values(array_filter(array_map(
                                fn ($p) => SarprasAsset::normalizePlate($p),
                                preg_split('/[;,]+/', (string) $row['nomor_seri_atau_plat']) ?: [(string) $row['nomor_seri_atau_plat']]
                            )));
                            if ($parts !== []) {
                                $updates['plat_nomor_list'] = $parts;
                                $updates['nomor_seri_atau_plat'] = \Illuminate\Support\Str::limit(implode(', ', $parts), 100, '');
                            }
                        } else {
                            $updates['nomor_seri_atau_plat'] = $row['nomor_seri_atau_plat'];
                            $updates['plat_nomor_list'] = null;
                        }
                    }
                    if (($row['lokasi_penempatan'] ?? '') !== '') {
                        $updates['lokasi_penempatan'] = $row['lokasi_penempatan'];
                    }
                    if (($row['penanggung_jawab'] ?? '') !== '') {
                        $updates['penanggung_jawab'] = $row['penanggung_jawab'];
                    }
                    if (($row['sumber_perolehan'] ?? '') !== '') {
                        $updates['sumber_perolehan'] = $row['sumber_perolehan'];
                    }
                    if (($row['kondisi_saat_ini'] ?? '') !== '') {
                        $updates['kondisi_saat_ini'] = $row['kondisi_saat_ini'];
                    }
                    if (($row['catatan'] ?? '') !== '') {
                        $updates['catatan'] = $row['catatan'];
                    }

                    $asset->update($updates);
                    $updated++;

                    $logEntries[] = sprintf(
                        '[BARIS %d] %s | %s | Qty: %d | STATUS: UPDATE | Foto & Riwayat Insiden Dipertahankan',
                        $excelRow,
                        $asset->kode_aset,
                        $asset->nama_aset,
                        $asset->qty
                    );
                }
            }
        });

        $skipped = count($errorRows);
        $logFilename = $this->writeImportLogFile(
            sourceFilename: (string) ($preview['filename'] ?? 'sarpras_aset.xlsx'),
            actor: $actor,
            totalRows: count($rows),
            inserted: $inserted,
            updated: $updated,
            skipped: $skipped,
            entries: $logEntries
        );

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'total_processed' => $inserted + $updated,
            'log_filename' => $logFilename,
            'log_url' => route('sarpras.aset.import.log', ['filename' => $logFilename]),
        ];
    }

    public static function logDirectory(): string
    {
        return storage_path('app/import_logs');
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function createAssetWorkbook(string $sheetTitle, array $rows, bool $includeGuideSheet): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle, 0, 31));

        foreach (self::HEADERS as $idx => $title) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $title);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count(self::HEADERS));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');

        $stringCols = [1, 2, 3, 5, 6, 7, 8, 9, 10, 11];
        $rowNum = 2;
        foreach ($rows as $r) {
            foreach ($r as $idx => $val) {
                $colNum = $idx + 1;
                $colLetter = Coordinate::stringFromColumnIndex($colNum);
                $coord = "{$colLetter}{$rowNum}";
                if ($colNum === 4) {
                    $sheet->setCellValueExplicit($coord, (int) $val, DataType::TYPE_NUMERIC);
                } elseif (in_array($colNum, $stringCols, true)) {
                    $sheet->setCellValueExplicit($coord, (string) $val, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coord, $val);
                }
            }
            $rowNum++;
        }

        $lastRow = max(2, $rowNum - 1);
        $sheet->getStyle("A1:{$lastCol}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ]);

        for ($c = 1; $c <= count(self::HEADERS); $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        if ($includeGuideSheet) {
            $this->appendGuideSheet($spreadsheet);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function appendGuideSheet(Spreadsheet $spreadsheet): void
    {
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Panduan');

        $catNames = SarprasCategory::orderBy('nama')->pluck('nama')->implode(', ');
        if ($catNames === '') {
            $catNames = 'Kendaraan, Elektronik/IT, Pendingin, Furnitur, Bangunan/Instalasi, Lainnya';
        }

        $lines = [
            ['PANDUAN IMPORT DATA ASET SARPRAS KDKMP', ''],
            ['Kolom Wajib', 'nama_aset dan qty (jika sel qty kosong otomatis menjadi 1; angka bulat >= 1).'],
            ['Kolom Opsional', 'kode_aset, kategori, merk_tipe, nomor_seri_atau_plat, lokasi_penempatan, penanggung_jawab, sumber_perolehan, kondisi_saat_ini, catatan.'],
            ['Penomoran Kode Aset', 'Jika kode_aset dikosongkan pada data baru, sistem otomatis membuat SRP-YYYY-XXX. Bisa diisi kode manual/Agrinas asalkan unik.'],
            ['Mode Update Otomatis', 'Jika kode_aset (atau nama_aset tanpa membedakan huruf besar/kecil) sudah ada di database, sistem memperbarui qty & kolom opsional yang terisi TANPA menghapus foto maupun riwayat kejadian aset.'],
            ['Daftar Kategori Aktif', $catNames.' (Jika kosong atau tidak cocok, aset baru otomatis masuk kategori Lainnya).'],
            ['Pilihan Sumber Perolehan', implode(', ', SarprasAsset::SOURCES).' (default: Agrinas).'],
            ['Pilihan Kondisi Aset', implode(', ', SarprasAsset::CONDITIONS).' (default: Baik).'],
            ['Template Verval Kemenkop', 'Template 70 Sub-Item memuat daftar lengkap Checklist Verifikasi dan Validasi Aset KDKMP (SIMKOPDES) dengan qty sesuai Rcn checklist.'],
        ];

        $row = 1;
        foreach ($lines as [$label, $desc]) {
            $guide->setCellValue("A{$row}", $label);
            $guide->setCellValue("B{$row}", $desc);
            $row++;
        }

        $guide->getStyle('A1:B1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '134E5E']],
        ]);
        $guide->getStyle('A2:A9')->getFont()->setBold(true);
        $guide->getColumnDimension('A')->setWidth(28);
        $guide->getColumnDimension('B')->setWidth(95);
        $guide->getStyle('B1:B9')->getAlignment()->setWrapText(true);
    }

    private function normalizeHeaderName(string $raw): ?string
    {
        $norm = preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($raw))) ?? '';
        $norm = trim($norm, '_');

        return match ($norm) {
            'kode_aset', 'kode', 'asset_code', 'kode_barang' => 'kode_aset',
            'nama_aset', 'nama', 'nama_barang', 'item', 'uraian' => 'nama_aset',
            'kategori', 'category', 'kelompok' => 'kategori',
            'qty', 'jumlah', 'rcn', 'kuantitas' => 'qty',
            'merk_tipe', 'merk', 'tipe', 'merek' => 'merk_tipe',
            'nomor_seri_atau_plat', 'no_seri', 'nomor_seri', 'plat', 'plat_nomor', 'plat_nomor_list', 'serial_number' => 'nomor_seri_atau_plat',
            'lokasi_penempatan', 'lokasi', 'penempatan', 'ruangan' => 'lokasi_penempatan',
            'penanggung_jawab', 'pj', 'pic' => 'penanggung_jawab',
            'sumber_perolehan', 'sumber' => 'sumber_perolehan',
            'kondisi_saat_ini', 'kondisi' => 'kondisi_saat_ini',
            'catatan', 'keterangan', 'note', 'notes' => 'catatan',
            default => null,
        };
    }

    private function readCellAsTrimmedString(\PhpOffice\PhpSpreadsheet\Cell\Cell $cell): string
    {
        $val = $cell->getValue();
        if ($val === null) {
            return '';
        }
        if ($val instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            return trim($val->getPlainText());
        }

        return trim((string) $val);
    }

    /**
     * @param  array<string, string>  $raw
     * @param  array<string, SarprasAsset>  $byCode
     * @param  array<string, SarprasAsset>  $byName
     * @param  array<string, SarprasCategory>  $categoriesByLower
     * @param  array<string, int>  $seenCodes
     * @param  array<string, int>  $seenNames
     * @return array<string, mixed>
     */
    private function evaluateRow(
        int $rowNumber,
        array $raw,
        array $byCode,
        array $byName,
        array $categoriesByLower,
        string $defaultCategoryName,
        array &$seenCodes,
        array &$seenNames
    ): array {
        $kodeInput = strtoupper(trim((string) ($raw['kode_aset'] ?? '')));
        $nama = trim((string) ($raw['nama_aset'] ?? ''));
        $rawQty = trim((string) ($raw['qty'] ?? ''));
        $kategoriInput = trim((string) ($raw['kategori'] ?? ''));
        $sumberInput = trim((string) ($raw['sumber_perolehan'] ?? ''));
        $kondisiInput = trim((string) ($raw['kondisi_saat_ini'] ?? ''));

        $baseRow = [
            'row_number' => $rowNumber,
            'kode_aset' => $kodeInput,
            'nama_aset' => $nama,
            'kategori' => $kategoriInput,
            'kategori_resolved' => $defaultCategoryName,
            'kategori_matched' => false,
            'qty' => 1,
            'qty_raw' => $rawQty,
            'merk_tipe' => trim((string) ($raw['merk_tipe'] ?? '')),
            'nomor_seri_atau_plat' => trim((string) ($raw['nomor_seri_atau_plat'] ?? '')),
            'lokasi_penempatan' => trim((string) ($raw['lokasi_penempatan'] ?? '')),
            'penanggung_jawab' => trim((string) ($raw['penanggung_jawab'] ?? '')),
            'sumber_perolehan' => '',
            'kondisi_saat_ini' => '',
            'catatan' => trim((string) ($raw['catatan'] ?? '')),
            'existing_id' => null,
            'status' => 'error',
            'status_label' => 'Error',
            'message' => '',
        ];

        $errors = [];

        if ($nama === '') {
            $errors[] = 'Nama aset wajib diisi.';
        } elseif (mb_strlen($nama) > 180) {
            $errors[] = 'Nama aset maksimal 180 karakter.';
        }

        if ($kodeInput !== '' && mb_strlen($kodeInput) > 60) {
            $errors[] = 'Kode aset maksimal 60 karakter.';
        }

        // Validasi qty: default 1 jika kosong, harus bilangan bulat >= 1
        $qty = 1;
        if ($rawQty !== '') {
            $normalizedQty = str_replace(',', '.', $rawQty);
            if (! is_numeric($normalizedQty) || (float) $normalizedQty != (int) $normalizedQty || (int) $normalizedQty < 1) {
                $errors[] = "Qty '{$rawQty}' harus angka bulat minimal 1.";
            } else {
                $qty = (int) $normalizedQty;
            }
        }
        $baseRow['qty'] = $qty;

        // Validasi sumber_perolehan (opsional)
        $resolvedSumber = '';
        if ($sumberInput !== '') {
            foreach (SarprasAsset::SOURCES as $src) {
                if (mb_strtolower($src) === mb_strtolower($sumberInput)) {
                    $resolvedSumber = $src;
                    break;
                }
            }
            if ($resolvedSumber === '') {
                $errors[] = "Sumber '{$sumberInput}' tidak valid (pilih: ".implode('/', SarprasAsset::SOURCES).').';
            }
        }
        $baseRow['sumber_perolehan'] = $resolvedSumber;

        // Validasi kondisi_saat_ini (opsional)
        $resolvedKondisi = '';
        if ($kondisiInput !== '') {
            foreach (SarprasAsset::CONDITIONS as $cond) {
                if (mb_strtolower($cond) === mb_strtolower($kondisiInput)) {
                    $resolvedKondisi = $cond;
                    break;
                }
            }
            if ($resolvedKondisi === '') {
                $errors[] = "Kondisi '{$kondisiInput}' tidak valid (pilih: ".implode('/', SarprasAsset::CONDITIONS).').';
            }
        }
        $baseRow['kondisi_saat_ini'] = $resolvedKondisi;

        // Duplikat dalam file Excel yang sama
        if ($kodeInput !== '') {
            if (isset($seenCodes[$kodeInput])) {
                $errors[] = "Duplikat kode_aset '{$kodeInput}' di dalam file (baris {$seenCodes[$kodeInput]}).";
            } else {
                $seenCodes[$kodeInput] = $rowNumber;
            }
        }
        $nameLower = mb_strtolower($nama);
        if ($nameLower !== '') {
            if (isset($seenNames[$nameLower])) {
                $errors[] = "Duplikat nama_aset '{$nama}' di dalam file (baris {$seenNames[$nameLower]}).";
            } else {
                $seenNames[$nameLower] = $rowNumber;
            }
        }

        if ($errors !== []) {
            $baseRow['message'] = implode(' ', $errors);

            return $baseRow;
        }

        // Resolusi kategori (fallback aman ke Lainnya jika kosong / tidak ditemukan)
        $catKey = mb_strtolower($kategoriInput);
        if ($catKey !== '' && isset($categoriesByLower[$catKey])) {
            $baseRow['kategori_matched'] = true;
            $baseRow['kategori_resolved'] = $categoriesByLower[$catKey]->nama;
        }

        // Pencocokan duplikat untuk mode Update: kode_aset (jika diisi) atau nama_aset (case-insensitive)
        $existing = null;
        $matchReason = '';
        if ($kodeInput !== '' && isset($byCode[$kodeInput])) {
            $existing = $byCode[$kodeInput];
            $matchReason = "Cocok kode_aset '{$existing->kode_aset}'";
        } elseif ($nameLower !== '' && isset($byName[$nameLower])) {
            $existing = $byName[$nameLower];
            $matchReason = 'Cocok nama_aset';
        }

        if ($existing) {
            $baseRow['existing_id'] = $existing->id;
            $baseRow['kode_aset'] = $existing->kode_aset;
            $baseRow['kategori_resolved'] = $baseRow['kategori_matched']
                ? $baseRow['kategori_resolved']
                : ($existing->category?->nama ?? $defaultCategoryName);
            $baseRow['status'] = 'update';
            $baseRow['status_label'] = 'Update';
            $baseRow['message'] = "{$matchReason} — update qty ({$qty}) & field terisi tanpa hapus foto/riwayat.";

            return $baseRow;
        }

        $baseRow['status'] = 'new';
        $baseRow['status_label'] = 'Baru';
        $baseRow['sumber_perolehan'] = $resolvedSumber !== '' ? $resolvedSumber : 'Agrinas';
        $baseRow['kondisi_saat_ini'] = $resolvedKondisi !== '' ? $resolvedKondisi : 'Baik';
        $baseRow['message'] = $kodeInput !== ''
            ? "Aset baru dengan kode '{$kodeInput}' (kategori: {$baseRow['kategori_resolved']})."
            : "Aset baru — kode auto SRP-YYYY-XXX (kategori: {$baseRow['kategori_resolved']}).";

        return $baseRow;
    }

    /**
     * @param  array<int, string>  $entries
     */
    private function writeImportLogFile(
        string $sourceFilename,
        User $actor,
        int $totalRows,
        int $inserted,
        int $updated,
        int $skipped,
        array $entries
    ): string {
        $dir = self::logDirectory();
        File::ensureDirectoryExists($dir);

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $filename = 'sarpras_aset_import_'.$nowTz->format('Ymd_His').'_'.Str::random(5).'.txt';
        $absPath = $dir.'/'.$filename;

        $header = [
            '====================================================================',
            'LOG IMPORT EXCEL ASET SARPRAS - '.kdkmp_app_branding(),
            '====================================================================',
            'Waktu Proses  : '.$nowTz->format('d/m/Y H:i:s').' '.kdkmp_tz_label(),
            'Petugas       : '.$actor->name.' ('.$actor->role.')',
            'File Sumber   : '.$sourceFilename,
            'Total Baris   : '.$totalRows,
            'Berhasil Baru : '.$inserted,
            'Update Data   : '.$updated,
            'Error/Lewat   : '.$skipped,
            '--------------------------------------------------------------------',
            'RINCIAN PER BARIS:',
        ];

        $content = implode(PHP_EOL, array_merge($header, $entries, ['===================================================================='])).PHP_EOL;
        File::put($absPath, $content);

        return $filename;
    }
}
