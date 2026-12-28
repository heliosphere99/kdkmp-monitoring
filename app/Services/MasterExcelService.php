<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductPriceHistory;
use App\Models\StockMovement;
use App\Models\Unit;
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

class MasterExcelService
{
    public const TYPE_BARANG = 'barang';
    public const TYPE_WARGA = 'warga';

    public function __construct(private readonly SecurityCryptoService $crypto) {}

    public static function isValidType(string $type): bool
    {
        return in_array($type, [self::TYPE_BARANG, self::TYPE_WARGA], true);
    }

    /**
     * Build exported .xlsx spreadsheet honoring active filters from Master Data.
     */
    public function buildExportSpreadsheet(string $type, Request $request): Spreadsheet
    {
        return match ($type) {
            self::TYPE_BARANG => $this->buildBarangExportSpreadsheet($request),
            self::TYPE_WARGA => $this->buildWargaExportSpreadsheet($request),
            default => throw new \InvalidArgumentException("Tipe export tidak dikenal: {$type}"),
        };
    }

    /**
     * Build downloadable .xlsx import template with Sheet 1 (Header + Example) and Sheet 2 (Guide).
     */
    public function buildTemplateSpreadsheet(string $type): Spreadsheet
    {
        return match ($type) {
            self::TYPE_BARANG => $this->buildBarangTemplateSpreadsheet(),
            self::TYPE_WARGA => $this->buildWargaTemplateSpreadsheet(),
            default => throw new \InvalidArgumentException("Tipe template tidak dikenal: {$type}"),
        };
    }

    /**
     * Save Spreadsheet to a temporary file path ready for binary download.
     */
    public function writeSpreadsheetToTempFile(Spreadsheet $spreadsheet, string $prefix): string
    {
        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        $path = $dir . '/' . $prefix . '_' . date('Ymd_His') . '_' . Str::random(6) . '.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);

        return $path;
    }

    /**
     * Parse uploaded .xlsx into row-by-row preview payload WITHOUT mutating the database.
     */
    public function parseAndValidateUpload(string $type, UploadedFile $file, string $mode): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 2) {
            return [
                'type' => $type,
                'mode' => $mode,
                'filename' => $file->getClientOriginalName(),
                'summary' => ['total' => 0, 'new' => 0, 'update' => 0, 'error' => 0],
                'columns' => $this->previewColumns($type),
                'rows' => [],
            ];
        }

        // Read & normalize Row 1 headers
        $headerMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $rawHeader = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col) . '1')->getValue());
            $canonical = $this->normalizeHeaderName($type, $rawHeader);
            if ($canonical !== null) {
                $headerMap[$col] = $canonical;
            }
        }

        // Preload existing lookup indices for fast duplicate detection
        $existingKeys = $this->preloadExistingKeys($type);
        $seenInFile = [];

        $rows = [];
        $summary = ['total' => 0, 'new' => 0, 'update' => 0, 'error' => 0];

        for ($r = 2; $r <= $highestRow; $r++) {
            $rawAssoc = [];
            $isCompletelyBlank = true;

            foreach ($headerMap as $colIndex => $fieldKey) {
                $coord = Coordinate::stringFromColumnIndex($colIndex) . $r;
                $cell = $sheet->getCell($coord);
                $val = $this->extractCellValue($cell, $fieldKey);
                if ($val !== '') {
                    $isCompletelyBlank = false;
                }
                $rawAssoc[$fieldKey] = $val;
            }

            if ($isCompletelyBlank) {
                continue;
            }

            $evaluated = $type === self::TYPE_BARANG
                ? $this->evaluateBarangRow($r, $rawAssoc, $mode, $existingKeys, $seenInFile)
                : $this->evaluateWargaRow($r, $rawAssoc, $mode, $existingKeys, $seenInFile);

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
            'type' => $type,
            'mode' => $mode,
            'filename' => $file->getClientOriginalName(),
            'summary' => $summary,
            'columns' => $this->previewColumns($type),
            'rows' => $rows,
        ];
    }

    /**
     * Persist validated rows in a single DB transaction and generate an audit log TXT file.
     */
    public function commitPreview(array $preview, bool $ignoreErrors, User $actor): array
    {
        $type = $preview['type'];
        $mode = $preview['mode'];
        $rows = $preview['rows'] ?? [];

        $validRows = array_values(array_filter($rows, fn ($row) => in_array($row['status'], ['new', 'update'], true)));
        $errorRows = array_values(array_filter($rows, fn ($row) => $row['status'] === 'error'));

        if (count($rows) === 0) {
            throw new \RuntimeException('Tidak ada baris data yang dapat diproses.');
        }
        if (count($validRows) === 0) {
            throw new \RuntimeException('Seluruh baris berstatus tidak valid. Perbaiki file Excel terlebih dahulu.');
        }
        if (count($errorRows) > 0 && ! $ignoreErrors) {
            throw new \RuntimeException('Terdapat ' . count($errorRows) . ' baris error. Centang opsi "Tetap proses hanya baris yang valid" untuk melanjutkan.');
        }

        $logEntries = [];
        $inserted = 0;
        $updated = 0;

        DB::transaction(function () use ($type, $rows, $actor, &$logEntries, &$inserted, &$updated) {
            $unitCache = [];

            foreach ($rows as $row) {
                $excelRow = $row['row_number'];

                if ($row['status'] === 'error') {
                    $logEntries[] = "[BARIS {$excelRow}] GAGAL / DILEWATI: " . $row['message'];
                    continue;
                }

                if ($type === self::TYPE_BARANG) {
                    $result = $this->persistBarangRow($row, $actor, $unitCache);
                } else {
                    $result = $this->persistWargaRow($row);
                }

                if ($row['status'] === 'new') {
                    $inserted++;
                    $logEntries[] = "[BARIS {$excelRow}] BERHASIL (DATA BARU): {$result}";
                } else {
                    $updated++;
                    $logEntries[] = "[BARIS {$excelRow}] BERHASIL (UPDATE): {$result}";
                }
            }
        });

        $skipped = count($errorRows);
        $logFilename = $this->writeImportLogFile(
            type: $type,
            sourceFilename: (string) ($preview['filename'] ?? 'import.xlsx'),
            mode: $mode,
            actor: $actor,
            totalRows: count($rows),
            inserted: $inserted,
            updated: $updated,
            skipped: $skipped,
            entries: $logEntries
        );

        return [
            'type' => $type,
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'total_processed' => $inserted + $updated,
            'log_filename' => $logFilename,
            'log_url' => route('master.import.log', ['filename' => $logFilename]),
        ];
    }

    public static function logDirectory(): string
    {
        return storage_path('app/import_logs');
    }

    // =========================================================================
    // EXPORT BUILDERS
    // =========================================================================

    private function buildBarangExportSpreadsheet(Request $request): Spreadsheet
    {
        $query = Product::with(['unit', 'batches' => function ($q) {
            $q->where('qty_sisa', '>', 0)->orderBy('expired_date');
        }])->where('is_active', true);

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('nama', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%");
            });
        }
        if ($sumber = $request->query('sumber_barang')) {
            $query->where('sumber_barang', $sumber);
        }
        if ($segmen = $request->query('segmen_barang')) {
            $query->filterSegment($segmen);
        }
        if ($kat = $request->query('kategori')) {
            $query->where('kategori', $kat);
        }
        if ($khusus = $request->query('khusus')) {
            if ($khusus === 'subsidi') {
                $query->where('is_subsidi', true);
            } elseif ($khusus === 'non_expired') {
                $query->where('tanpa_kadaluarsa', true);
            } elseif ($khusus === 'gas') {
                $query->where('is_gas_lpg', true);
            } elseif ($khusus === 'pupuk') {
                $query->where('is_pupuk_subsidi', true);
            } elseif ($khusus === 'kritis') {
                $query->whereColumn('stok_jual', '<=', 'stok_kritis');
            }
        }

        $products = $query->orderBy('nama')->get();

        $headers = [
            'kode_barcode',
            'nama_barang',
            'kategori',
            'sumber_barang',
            'satuan',
            'harga_beli',
            'harga_jual',
            'stok_awal',
            'stok_gudang',
            'stok_minimum',
            'tanggal_kedaluwarsa',
            'keterangan',
            'status_aktif',
        ];

        $rows = [];
        foreach ($products as $p) {
            $earliestBatch = $p->batches->first();
            $expDate = (! $p->tanpa_kadaluarsa && $earliestBatch && $earliestBatch->expired_date)
                ? $earliestBatch->expired_date->format('Y-m-d')
                : '';

            $rows[] = [
                (string) ($p->barcode ?: $p->sku),
                (string) $p->nama,
                (string) ($p->kategori ?: 'Lainnya'),
                (string) ($p->sumber_barang ?: 'AGRINAS'),
                (string) ($p->unit?->nama ?? 'Pcs'),
                (float) ($p->harga_beli ?? 0),
                (float) ($p->harga_jual ?? 0),
                (float) ($p->stok_jual ?? 0),
                (float) ($p->stok_gudang ?? 0),
                (float) ($p->stok_kritis ?? 5),
                $expDate,
                (string) ($p->keterangan_kemasan ?? ''),
                $p->is_active ? 'Aktif' : 'Nonaktif',
            ];
        }

        $spreadsheet = new Spreadsheet();
        $this->populateStyledWorksheet(
            sheet: $spreadsheet->getActiveSheet(),
            title: 'Master Barang',
            headers: $headers,
            rows: $rows,
            textColumnIndexes: [1], // kode_barcode as Text (@)
            mandatoryColumnIndexes: [2, 3, 5, 7],
            currencyColumnIndexes: [6, 7]
        );

        return $spreadsheet;
    }

    private function buildWargaExportSpreadsheet(Request $request): Spreadsheet
    {
        $query = Customer::query()->where('is_active', true);

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $hash = $this->crypto->hash($q);
            $query->where(function ($sub) use ($q, $hash) {
                $sub->where('nama_lengkap', 'like', "%{$q}%")
                    ->orWhere('no_whatsapp', 'like', "%{$q}%")
                    ->orWhere('nomor_anggota', 'like', "%{$q}%")
                    ->orWhere('nama_poktan', 'like', "%{$q}%")
                    ->orWhere('alamat_singkat', 'like', "%{$q}%")
                    ->orWhere('rt', 'like', "%{$q}%")
                    ->orWhere('rw', 'like', "%{$q}%")
                    ->orWhere('nik_hash', $hash);
            });
        }
        if ($wilayah = $request->query('asal_wilayah')) {
            $query->where('asal_wilayah', $wilayah);
        }
        if ($rtFilter = Customer::normalizeRtRw((string) $request->query('rt', ''))) {
            $query->where('rt', $rtFilter);
        }
        if ($rwFilter = Customer::normalizeRtRw((string) $request->query('rw', ''))) {
            $query->where('rw', $rwFilter);
        }
        if ($status = $request->query('status_khusus')) {
            if ($status === 'anggota') {
                $query->where('is_anggota_koperasi', true);
            } elseif ($status === 'petani') {
                $query->where('is_petani_erdkk', true);
            }
        }

        $customers = $query
            ->orderBy('rw')
            ->orderBy('rt')
            ->orderBy('nama_lengkap')
            ->get();

        $headers = [
            'nama_lengkap',
            'jenis_warga',
            'nik',
            'no_kk',
            'no_hp',
            'rt',
            'rw',
            'alamat',
            'kategori_penerima',
            'status_aktif',
        ];

        $rows = [];
        foreach ($customers as $c) {
            $nikPlain = $this->crypto->decrypt($c->nik_encrypted) ?: (string) ($c->nik_masked ?? '');
            $kkPlain = $this->crypto->decrypt($c->kk_encrypted) ?: (string) ($c->kk_masked ?? '');
            [$parsedRt, $parsedRw, $cleanAlamat] = Customer::extractRtRwFromText((string) ($c->alamat_singkat ?? ''));
            $rt = Customer::normalizeRtRw($c->rt) ?? $parsedRt ?? '';
            $rw = Customer::normalizeRtRw($c->rw) ?? $parsedRw ?? '';

            $kategoriPenerima = match (true) {
                $c->is_anggota_koperasi && $c->is_petani_erdkk => 'Anggota Koperasi & Petani e-RDKK',
                (bool) $c->is_anggota_koperasi => 'Anggota Koperasi',
                (bool) $c->is_petani_erdkk => 'Petani e-RDKK',
                default => 'Umum',
            };

            $jenisWarga = $c->asal_wilayah === 'Luar Desa' ? 'Warga Luar' : 'Warga Desa';

            $rows[] = [
                (string) $c->nama_lengkap,
                $jenisWarga,
                (string) $nikPlain,
                (string) $kkPlain,
                (string) ($c->no_whatsapp ?? ''),
                $rt,
                $rw,
                $cleanAlamat,
                $kategoriPenerima,
                $c->is_active ? 'Aktif' : 'Nonaktif',
            ];
        }

        $spreadsheet = new Spreadsheet();
        $this->populateStyledWorksheet(
            sheet: $spreadsheet->getActiveSheet(),
            title: 'Master Warga',
            headers: $headers,
            rows: $rows,
            textColumnIndexes: [3, 4, 5, 6, 7], // nik, no_kk, no_hp, rt, rw formatted Text (@)
            mandatoryColumnIndexes: [1, 2, 3],
            currencyColumnIndexes: []
        );

        return $spreadsheet;
    }

    // =========================================================================
    // TEMPLATE BUILDERS
    // =========================================================================

    private function buildBarangTemplateSpreadsheet(): Spreadsheet
    {
        $headers = [
            'kode_barcode',
            'nama_barang *',
            'kategori *',
            'sumber_barang',
            'satuan *',
            'harga_beli',
            'harga_jual *',
            'stok_awal',
            'stok_minimum',
            'tanggal_kedaluwarsa',
            'keterangan',
        ];

        $exampleRows = [
            [
                '8991002101234',
                'Beras Premium Cap Delima 5 Kg',
                'Sembako & Pangan',
                'AGRINAS',
                'Sak',
                68000,
                72500,
                40,
                5,
                '2027-06-30',
                'Kemasan karung 5 kg siap jual eceran',
            ],
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $this->populateStyledWorksheet(
            sheet: $sheet,
            title: 'Template Import Barang',
            headers: $headers,
            rows: $exampleRows,
            textColumnIndexes: [1, 10], // kode_barcode, tanggal_kedaluwarsa
            mandatoryColumnIndexes: [2, 3, 5, 7],
            currencyColumnIndexes: [6, 7],
            preformatRows: 250
        );

        // Sheet 2: Panduan Pengisian
        $guideSheet = $spreadsheet->createSheet();
        $unitsList = Unit::where('is_active', true)->orderBy('nama')->pluck('nama')->implode(', ');
        $guideRows = [
            ['kode_barcode', 'Opsional', 'Format Text (@). Isi SKU/Barcode unik. Kosongkan jika ingin auto-generate kode BRG-...', '8991002101234'],
            ['nama_barang *', 'WAJIB', 'Nama lengkap produk/komoditas beserta ukuran jika perlu.', 'Beras Premium Cap Delima 5 Kg'],
            ['kategori *', 'WAJIB', 'Pilih salah satu: ' . implode(', ', Product::categoryNames(true)), 'Sembako'],
            ['sumber_barang', 'Opsional', 'Isi AGRINAS atau UMKM (default: AGRINAS).', 'AGRINAS'],
            ['satuan *', 'WAJIB', 'Satuan utama stok barang (tersedia: ' . ($unitsList ?: 'Pcs, Kg, Liter, Sak, Tabung, Dus') . '). Satuan baru otomatis dibuat.', 'Sak'],
            ['harga_beli', 'Opsional', 'Angka >= 0 (tanpa huruf, default: 0).', '68000'],
            ['harga_jual *', 'WAJIB', 'Angka >= 0 harga jual ke konsumen.', '72500'],
            ['stok_awal', 'Opsional', 'Jumlah stok etalase/jual awal (angka >= 0, default: 0).', '40'],
            ['stok_minimum', 'Opsional', 'Batas peringatan stok kritis/menipis (default: 5).', '5'],
            ['tanggal_kedaluwarsa', 'Opsional', 'Format YYYY-MM-DD (contoh: 2027-06-30). Kosongkan bila non-expired.', '2027-06-30'],
            ['keterangan', 'Opsional', 'Catatan tambahan / informasi kemasan.', 'Kemasan karung 5 kg'],
        ];
        $this->populateGuideWorksheet($guideSheet, 'Panduan Kolom Barang', $guideRows);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function buildWargaTemplateSpreadsheet(): Spreadsheet
    {
        $headers = [
            'nama_lengkap *',
            'jenis_warga *',
            'nik *',
            'no_kk',
            'no_hp',
            'rt *',
            'rw *',
            'alamat',
            'kategori_penerima',
            'status_aktif',
        ];

        $exampleRows = [
            [
                'Siti Aminah',
                'Warga Desa',
                '3328105408850001',
                '3328101205100003',
                '081234567890',
                '001',
                '005',
                'Dusun Krajan Desa Lawatan',
                'Anggota Koperasi',
                'Aktif',
            ],
            [
                'Budi Santoso',
                'Warga Luar',
                '3328111503800004',
                '3328110809120007',
                '085612345678',
                '004',
                '012',
                'Jl. Merdeka No. 18 Desa Sebelah',
                'Umum',
                'Aktif',
            ],
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $this->populateStyledWorksheet(
            sheet: $sheet,
            title: 'Template Import Warga',
            headers: $headers,
            rows: $exampleRows,
            textColumnIndexes: [3, 4, 5, 6, 7], // nik, no_kk, no_hp, rt, rw
            mandatoryColumnIndexes: [1, 2, 3, 6, 7],
            currencyColumnIndexes: [],
            preformatRows: 250
        );

        $guideSheet = $spreadsheet->createSheet();
        $guideRows = [
            ['nama_lengkap *', 'WAJIB', 'Nama lengkap warga/konsumen sesuai KTP.', 'Siti Aminah'],
            ['jenis_warga *', 'WAJIB', 'Isi "Warga Desa" atau "Warga Luar" (Luar Desa).', 'Warga Desa'],
            ['nik *', 'WAJIB', 'WAJIB Format Text (@) dan tepat 16 digit angka tanpa spasi/tanda baca.', '3328105408850001'],
            ['no_kk', 'Opsional', 'Format Text (@), tepat 16 digit angka jika diisi.', '3328101205100003'],
            ['no_hp', 'Opsional', 'Format Text (@), nomor HP/WhatsApp aktif (contoh: 081234567890).', '081234567890'],
            ['rt *', 'Wajib (Warga Desa)', 'Format Text (@) 3 digit standar KTP & Dukcapil (001–999, contoh: 001 atau 004).', '001'],
            ['rw *', 'Wajib (Warga Desa)', 'Format Text (@) 3 digit standar KTP & Dukcapil (001–999, contoh: 005 atau 012).', '005'],
            ['alamat', 'Wajib utk Luar', 'Wajib diisi apabila jenis_warga = Warga Luar. Isi dusun/jalan tanpa perlu mengulang RT/RW.', 'Dusun Krajan Desa Lawatan'],
            ['kategori_penerima', 'Opsional', 'Pilih: Umum, Anggota Koperasi, Petani e-RDKK, atau Anggota Koperasi & Petani e-RDKK.', 'Anggota Koperasi'],
            ['status_aktif', 'Opsional', 'Isi "Aktif" atau "Nonaktif" (default: Aktif).', 'Aktif'],
        ];
        $this->populateGuideWorksheet($guideSheet, 'Panduan Kolom Warga', $guideRows);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    // =========================================================================
    // SPREADSHEET STYLING HELPERS (SHARED)
    // =========================================================================

    private function populateStyledWorksheet(
        $sheet,
        string $title,
        array $headers,
        array $rows,
        array $textColumnIndexes = [],
        array $mandatoryColumnIndexes = [],
        array $currencyColumnIndexes = [],
        int $preformatRows = 0
    ): void {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $colCount = count($headers);

        // Header row styling
        foreach ($headers as $idx => $heading) {
            $colNum = $idx + 1;
            $coord = Coordinate::stringFromColumnIndex($colNum) . '1';
            $sheet->setCellValue($coord, $heading);

            $isMandatory = in_array($colNum, $mandatoryColumnIndexes, true) || str_contains($heading, '*');
            $bgColor = $isMandatory ? '134E5E' : '334155';

            $sheet->getStyle($coord)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgColor]],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
            ]);
        }
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->freezePane('A2');

        // Data rows
        $rowNum = 2;
        foreach ($rows as $rowValues) {
            foreach ($rowValues as $idx => $val) {
                $colNum = $idx + 1;
                $coord = Coordinate::stringFromColumnIndex($colNum) . $rowNum;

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
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                    ],
                ]);
            }
            $rowNum++;
        }

        // Pre-format blank template rows as Text (@) on sensitive numeric string columns
        if ($preformatRows > $rowNum) {
            foreach ($textColumnIndexes as $colNum) {
                $colLetter = Coordinate::stringFromColumnIndex($colNum);
                $sheet->getStyle("{$colLetter}2:{$colLetter}{$preformatRows}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
        }

        // Auto-size columns with generous padding
        for ($col = 1; $col <= $colCount; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $sheet->calculateColumnWidths();
        for ($col = 1; $col <= $colCount; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $w = $sheet->getColumnDimension($colLetter)->getWidth();
            $sheet->getColumnDimension($colLetter)->setAutoSize(false);
            $sheet->getColumnDimension($colLetter)->setWidth(max(14, min(42, ($w > 0 ? $w + 3 : 18))));
        }

        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setAutoFilter("A1:{$lastCol}1");
    }

    private function populateGuideWorksheet($sheet, string $title, array $guideRows): void
    {
        $headers = ['Nama Kolom', 'Sifat', 'Aturan & Petunjuk Pengisian', 'Contoh Nilai'];
        $this->populateStyledWorksheet(
            sheet: $sheet,
            title: $title,
            headers: $headers,
            rows: $guideRows,
            textColumnIndexes: [4],
            mandatoryColumnIndexes: [1, 2]
        );
        $sheet->getColumnDimension('C')->setWidth(56);
    }

    // =========================================================================
    // HEADER & CELL PARSING HELPERS
    // =========================================================================

    private function normalizeHeaderName(string $type, string $rawHeader): ?string
    {
        $clean = strtolower(trim($rawHeader));
        $clean = str_replace(['*', '(', ')'], '', $clean);
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean);
        $clean = trim((string) $clean, '_');

        $aliases = $type === self::TYPE_BARANG
            ? [
                'kode_barcode' => 'kode_barcode',
                'kode' => 'kode_barcode',
                'barcode' => 'kode_barcode',
                'sku' => 'kode_barcode',
                'nama_barang' => 'nama_barang',
                'nama_produk' => 'nama_barang',
                'nama' => 'nama_barang',
                'kategori' => 'kategori',
                'sumber_barang' => 'sumber_barang',
                'sumber' => 'sumber_barang',
                'satuan' => 'satuan',
                'unit' => 'satuan',
                'harga_beli' => 'harga_beli',
                'hpp' => 'harga_beli',
                'harga_jual' => 'harga_jual',
                'harga' => 'harga_jual',
                'stok_awal' => 'stok_awal',
                'stok_jual' => 'stok_awal',
                'stok' => 'stok_awal',
                'stok_minimum' => 'stok_minimum',
                'stok_kritis' => 'stok_minimum',
                'tanggal_kedaluwarsa' => 'tanggal_kedaluwarsa',
                'tgl_kedaluwarsa' => 'tanggal_kedaluwarsa',
                'expired_date' => 'tanggal_kedaluwarsa',
                'kedaluwarsa' => 'tanggal_kedaluwarsa',
                'keterangan' => 'keterangan',
                'keterangan_kemasan' => 'keterangan',
                'status_aktif' => 'status_aktif',
            ]
            : [
                'nama_lengkap' => 'nama_lengkap',
                'nama_warga' => 'nama_lengkap',
                'nama' => 'nama_lengkap',
                'jenis_warga' => 'jenis_warga',
                'asal_wilayah' => 'jenis_warga',
                'nik' => 'nik',
                'no_kk' => 'no_kk',
                'kk' => 'no_kk',
                'no_hp' => 'no_hp',
                'hp' => 'no_hp',
                'no_wa' => 'no_hp',
                'no_whatsapp' => 'no_hp',
                'rt' => 'rt',
                'rw' => 'rw',
                'alamat' => 'alamat',
                'alamat_singkat' => 'alamat',
                'kategori_penerima' => 'kategori_penerima',
                'kategori' => 'kategori_penerima',
                'status_aktif' => 'status_aktif',
                'status' => 'status_aktif',
            ];

        return $aliases[$clean] ?? null;
    }

    private function extractCellValue($cell, string $fieldKey): string
    {
        $raw = $cell->getValue();
        if ($raw === null) {
            return '';
        }

        // Date cell in Excel serial number format
        if ($fieldKey === 'tanggal_kedaluwarsa' && is_numeric($raw) && ExcelDate::isDateTime($cell)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $raw)->format('Y-m-d');
            } catch (\Throwable) {
                // fallback to string handling below
            }
        }

        if ($cell->getDataType() === DataType::TYPE_NUMERIC && is_numeric($raw)) {
            if (in_array($fieldKey, ['nik', 'no_kk', 'kode_barcode', 'no_hp', 'rt', 'rw'], true)) {
                return sprintf('%.0f', (float) $raw);
            }
            // Strip unnecessary trailing .00 on regular numbers
            if ((float) $raw == (int) $raw) {
                return (string) (int) $raw;
            }
            return rtrim(rtrim(number_format((float) $raw, 2, '.', ''), '0'), '.');
        }

        $str = trim((string) $raw);
        // Remove Excel leading text escape apostrophe if any
        if (str_starts_with($str, "'")) {
            $str = ltrim($str, "'");
        }

        return trim($str);
    }

    // =========================================================================
    // ROW VALIDATION & EVALUATION
    // =========================================================================

    private function preloadExistingKeys(string $type): array
    {
        if ($type === self::TYPE_BARANG) {
            $map = [];
            Product::select(['id', 'sku', 'barcode', 'nama'])->get()->each(function (Product $p) use (&$map) {
                if ($p->sku) {
                    $map[strtoupper(trim($p->sku))] = ['id' => $p->id, 'nama' => $p->nama, 'sku' => $p->sku];
                }
                if ($p->barcode) {
                    $map[strtoupper(trim($p->barcode))] = ['id' => $p->id, 'nama' => $p->nama, 'sku' => $p->sku];
                }
            });
            return $map;
        }

        $map = [];
        Customer::whereNotNull('nik_hash')->select(['id', 'nik_hash', 'nama_lengkap', 'nik_masked'])->get()->each(function (Customer $c) use (&$map) {
            $map[$c->nik_hash] = ['id' => $c->id, 'nama' => $c->nama_lengkap, 'nik_masked' => $c->nik_masked];
        });
        return $map;
    }

    private function evaluateBarangRow(int $rowNumber, array $raw, string $mode, array $existingKeys, array &$seenInFile): array
    {
        $errors = [];

        $kode = trim((string) ($raw['kode_barcode'] ?? ''));
        $nama = trim((string) ($raw['nama_barang'] ?? ''));
        $kategoriRaw = trim((string) ($raw['kategori'] ?? ''));
        $sumberRaw = strtoupper(trim((string) ($raw['sumber_barang'] ?? '')));
        $satuan = trim((string) ($raw['satuan'] ?? ''));
        $hargaBeliRaw = trim((string) ($raw['harga_beli'] ?? ''));
        $hargaJualRaw = trim((string) ($raw['harga_jual'] ?? ''));
        $stokAwalRaw = trim((string) ($raw['stok_awal'] ?? ''));
        $stokMinRaw = trim((string) ($raw['stok_minimum'] ?? ''));
        $expRaw = trim((string) ($raw['tanggal_kedaluwarsa'] ?? ''));
        $ket = trim((string) ($raw['keterangan'] ?? ''));

        if ($nama === '') {
            $errors[] = 'Nama Barang wajib diisi';
        }

        $kategori = $this->resolveProductCategory($kategoriRaw);
        if ($kategoriRaw === '') {
            $errors[] = 'Kategori wajib diisi';
        } elseif ($kategori === null) {
            $errors[] = "Kategori \"{$kategoriRaw}\" tidak dikenal";
        }

        if ($satuan === '') {
            $errors[] = 'Satuan wajib diisi';
        }

        $hargaJual = $this->parseNumeric($hargaJualRaw);
        if ($hargaJualRaw === '' || $hargaJual === null || $hargaJual < 0) {
            $errors[] = 'Harga Jual wajib angka >= 0';
        }

        $hargaBeli = $hargaBeliRaw === '' ? 0.0 : $this->parseNumeric($hargaBeliRaw);
        if ($hargaBeliRaw !== '' && ($hargaBeli === null || $hargaBeli < 0)) {
            $errors[] = 'Harga Beli harus berupa angka >= 0';
        }

        $stokAwal = $stokAwalRaw === '' ? 0.0 : $this->parseNumeric($stokAwalRaw);
        if ($stokAwalRaw !== '' && ($stokAwal === null || $stokAwal < 0)) {
            $errors[] = 'Stok Awal harus angka >= 0';
        }

        $stokMin = $stokMinRaw === '' ? 5.0 : $this->parseNumeric($stokMinRaw);
        if ($stokMinRaw !== '' && ($stokMin === null || $stokMin < 0)) {
            $errors[] = 'Stok Minimum harus angka >= 0';
        }

        $expDate = null;
        if ($expRaw !== '' && $expRaw !== '-') {
            $expDate = $this->parseDateString($expRaw);
            if ($expDate === null) {
                $errors[] = "Tanggal Kedaluwarsa \"{$expRaw}\" tidak valid (gunakan YYYY-MM-DD)";
            }
        }

        $sumber = in_array($sumberRaw, ['AGRINAS', 'UMKM'], true)
            ? $sumberRaw
            : ($kategori === 'Produk UMKM' ? 'UMKM' : 'AGRINAS');

        $existingMatch = null;
        if ($kode !== '') {
            $keyUpper = strtoupper($kode);
            if (isset($seenInFile[$keyUpper])) {
                $errors[] = "Duplikat Kode/Barcode di baris {$seenInFile[$keyUpper]}";
            } else {
                $seenInFile[$keyUpper] = $rowNumber;
            }
            $existingMatch = $existingKeys[$keyUpper] ?? null;
        }

        if ($existingMatch && $mode === 'insert_only') {
            $errors[] = "Kode \"{$kode}\" sudah ada di database (mode Lewati Duplikat)";
        }

        $status = count($errors) > 0
            ? 'error'
            : ($existingMatch ? 'update' : 'new');

        $message = match ($status) {
            'new' => 'Siap ditambahkan' . ($kode === '' ? ' (Kode auto-generate)' : ''),
            'update' => 'Akan memperbarui: ' . $existingMatch['nama'] . ' [' . $existingMatch['sku'] . ']',
            default => implode('; ', $errors),
        };

        return [
            'row_number' => $rowNumber,
            'status' => $status,
            'message' => $message,
            'existing_id' => $existingMatch['id'] ?? null,
            'display' => [
                'kode_barcode' => $kode !== '' ? $kode : '(Auto)',
                'nama_barang' => $nama ?: '-',
                'kategori' => $kategori ?? ($kategoriRaw ?: '-'),
                'sumber_barang' => $sumber,
                'satuan' => $satuan ?: '-',
                'harga_beli' => $hargaBeli ?? 0,
                'harga_jual' => $hargaJual ?? 0,
                'stok_awal' => $stokAwal ?? 0,
                'stok_minimum' => $stokMin ?? 5,
                'tanggal_kedaluwarsa' => $expDate ?: '-',
                'keterangan' => $ket ?: '-',
            ],
            'payload' => [
                'kode_barcode' => $kode,
                'nama' => $nama,
                'kategori' => $kategori,
                'sumber_barang' => $sumber,
                'satuan' => $satuan,
                'harga_beli' => $hargaBeli ?? 0.0,
                'harga_jual' => $hargaJual ?? 0.0,
                'stok_awal' => $stokAwal ?? 0.0,
                'stok_minimum' => $stokMin ?? 5.0,
                'tanggal_kedaluwarsa' => $expDate,
                'keterangan' => $ket,
            ],
        ];
    }

    private function evaluateWargaRow(int $rowNumber, array $raw, string $mode, array $existingKeys, array &$seenInFile): array
    {
        $errors = [];

        $nama = trim((string) ($raw['nama_lengkap'] ?? ''));
        $jenisRaw = trim((string) ($raw['jenis_warga'] ?? ''));
        $nikRaw = preg_replace('/[\s\-\.]+/', '', trim((string) ($raw['nik'] ?? '')));
        $kkRaw = preg_replace('/[\s\-\.]+/', '', trim((string) ($raw['no_kk'] ?? '')));
        $hpRaw = trim((string) ($raw['no_hp'] ?? ''));
        $rtRaw = trim((string) ($raw['rt'] ?? ''));
        $rwRaw = trim((string) ($raw['rw'] ?? ''));
        $alamat = trim((string) ($raw['alamat'] ?? ''));
        $katPenerima = trim((string) ($raw['kategori_penerima'] ?? ''));
        $statusAktifRaw = strtolower(trim((string) ($raw['status_aktif'] ?? '')));

        [$extractedRt, $extractedRw, $cleanAlamatInput] = Customer::extractRtRwFromText($alamat);
        $rt = $rtRaw !== '' ? Customer::normalizeRtRw($rtRaw) : $extractedRt;
        $rw = $rwRaw !== '' ? Customer::normalizeRtRw($rwRaw) : $extractedRw;

        if ($nama === '') {
            $errors[] = 'Nama Lengkap wajib diisi';
        }

        $asalWilayah = match (strtolower($jenisRaw)) {
            'warga desa', 'desa' => 'Warga Desa',
            'warga luar', 'luar desa', 'luar' => 'Luar Desa',
            default => null,
        };
        if ($jenisRaw === '') {
            $errors[] = 'Jenis Warga wajib diisi (Warga Desa / Warga Luar)';
        } elseif ($asalWilayah === null) {
            $errors[] = "Jenis Warga \"{$jenisRaw}\" harus Warga Desa atau Warga Luar";
        }

        if ($rtRaw !== '' && $rt === null) {
            $errors[] = "Format RT \"{$rtRaw}\" harus angka 3 digit standar KTP/Dukcapil (001–999, contoh: 001)";
        }
        if ($rwRaw !== '' && $rw === null) {
            $errors[] = "Format RW \"{$rwRaw}\" harus angka 3 digit standar KTP/Dukcapil (001–999, contoh: 005)";
        }
        if ($asalWilayah === 'Warga Desa') {
            if ($rt === null) {
                $errors[] = 'RT wajib diisi untuk Warga Desa (format 3 digit: 001–999)';
            }
            if ($rw === null) {
                $errors[] = 'RW wajib diisi untuk Warga Desa (format 3 digit: 001–999)';
            }
        }

        if ($nikRaw === '') {
            $errors[] = 'NIK wajib diisi';
        } elseif (! preg_match('/^\d{16}$/', $nikRaw)) {
            $errors[] = preg_match('/e\+/i', (string) ($raw['nik'] ?? ''))
                ? 'NIK terbaca sebagai notasi ilmiah Excel; pastikan sel berformat Text (@) dan 16 digit'
                : "NIK harus tepat 16 digit angka (terbaca " . strlen($nikRaw) . " karakter)";
        }

        if ($kkRaw !== '' && ! preg_match('/^\d{16}$/', $kkRaw)) {
            $errors[] = "No KK harus tepat 16 digit angka jika diisi";
        }

        $noHp = $this->normalizePhone($hpRaw);
        if ($hpRaw !== '' && ($noHp === null || strlen($noHp) < 9 || strlen($noHp) > 15)) {
            $errors[] = "Format No HP \"{$hpRaw}\" tidak valid (9-15 digit)";
        }

        $cleanAlamat = $cleanAlamatInput !== '' ? $cleanAlamatInput : $alamat;
        if ($rt !== null || $rw !== null) {
            $cleanAlamat = $cleanAlamatInput;
        }
        if ($asalWilayah === 'Luar Desa' && trim($cleanAlamat) === '' && $rt === null && $rw === null) {
            $errors[] = 'Alamat wajib diisi untuk Warga Luar';
        }

        [$isAnggota, $isPetani] = $this->parseKategoriPenerima($katPenerima);
        $isActive = ! in_array($statusAktifRaw, ['nonaktif', 'non-aktif', 'tidak', '0', 'false', 'inactive'], true);

        $existingMatch = null;
        if (preg_match('/^\d{16}$/', $nikRaw)) {
            if (isset($seenInFile[$nikRaw])) {
                $errors[] = "Duplikat NIK di baris {$seenInFile[$nikRaw]}";
            } else {
                $seenInFile[$nikRaw] = $rowNumber;
            }
            $nikHash = $this->crypto->hash($nikRaw);
            $existingMatch = $existingKeys[$nikHash] ?? null;
        }

        if ($existingMatch && $mode === 'insert_only') {
            $errors[] = "NIK sudah terdaftar a.n. {$existingMatch['nama']} (mode Lewati Duplikat)";
        }

        $status = count($errors) > 0
            ? 'error'
            : ($existingMatch ? 'update' : 'new');

        $message = match ($status) {
            'new' => 'Siap didaftarkan sebagai data baru',
            'update' => "Akan memperbarui data a.n. {$existingMatch['nama']}",
            default => implode('; ', $errors),
        };

        $jenisDisplay = $asalWilayah === 'Luar Desa' ? 'Warga Luar' : ($asalWilayah ?? ($jenisRaw ?: '-'));
        $rtRwDisplay = Customer::formatRtRwLabel($rt, $rw);

        return [
            'row_number' => $rowNumber,
            'status' => $status,
            'message' => $message,
            'existing_id' => $existingMatch['id'] ?? null,
            'display' => [
                'nama_lengkap' => $nama ?: '-',
                'jenis_warga' => $jenisDisplay,
                'rt_rw' => $rtRwDisplay,
                'nik' => $nikRaw ?: '-',
                'no_kk' => $kkRaw ?: '-',
                'no_hp' => $noHp ?: '-',
                'alamat' => $cleanAlamat ?: '-',
                'kategori_penerima' => $katPenerima !== '' ? $katPenerima : 'Umum',
                'status_aktif' => $isActive ? 'Aktif' : 'Nonaktif',
            ],
            'payload' => [
                'nama_lengkap' => $nama,
                'asal_wilayah' => $asalWilayah ?? 'Warga Desa',
                'rt' => $rt,
                'rw' => $rw,
                'nik' => $nikRaw,
                'no_kk' => $kkRaw !== '' ? $kkRaw : null,
                'no_whatsapp' => $noHp,
                'alamat_singkat' => $cleanAlamat !== '' ? $cleanAlamat : null,
                'is_anggota_koperasi' => $isAnggota,
                'is_petani_erdkk' => $isPetani,
                'is_active' => $isActive,
            ],
        ];
    }

    // =========================================================================
    // DB PERSISTENCE HELPERS (EXECUTED INSIDE DB TRANSACTION)
    // =========================================================================

    private function persistBarangRow(array $row, User $actor, array &$unitCache): string
    {
        $p = $row['payload'];

        // Resolve or auto-create Unit
        $unitKey = strtolower($p['satuan']);
        if (! isset($unitCache[$unitKey])) {
            $unit = Unit::whereRaw('LOWER(nama) = ?', [$unitKey])
                ->orWhereRaw('LOWER(kode) = ?', [$unitKey])
                ->first();

            if (! $unit) {
                $kodeUnit = strtoupper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $p['satuan']) ?: 'UNIT', 16, ''));
                while (Unit::where('kode', $kodeUnit)->exists()) {
                    $kodeUnit = Str::limit($kodeUnit, 12, '') . random_int(10, 99);
                }
                $unit = Unit::create([
                    'kode' => $kodeUnit,
                    'nama' => $p['satuan'],
                    'is_active' => true,
                ]);
            }
            $unitCache[$unitKey] = $unit->id;
        }
        $unitId = $unitCache[$unitKey];

        $product = null;
        if (! empty($row['existing_id'])) {
            $product = Product::find($row['existing_id']);
        }

        $isNew = $product === null;
        if ($isNew) {
            $sku = $p['kode_barcode'] !== ''
                ? strtoupper(Str::limit($p['kode_barcode'], 60, ''))
                : $this->generateUniqueProductSku();

            while (Product::where('sku', $sku)->exists()) {
                $sku = $this->generateUniqueProductSku();
            }

            $catRecord = Product::resolveCategoryRecord($p['kategori']);

            $product = Product::create([
                'sku' => $sku,
                'barcode' => $p['kode_barcode'] !== '' ? $p['kode_barcode'] : null,
                'qr_payload' => 'KDKMP|' . $sku,
                'nama' => $p['nama'],
                'sumber_barang' => $p['sumber_barang'],
                'product_category_id' => $catRecord?->id,
                'kategori' => $catRecord?->nama ?: $p['kategori'],
                'is_subsidi' => in_array($p['kategori'], ['Gas LPG', 'Pupuk Subsidi'], true),
                'tanpa_kadaluarsa' => empty($p['tanggal_kedaluwarsa']),
                'unit_id' => $unitId,
                'keterangan_kemasan' => $p['keterangan'] !== '' ? $p['keterangan'] : null,
                'is_gas_lpg' => $p['kategori'] === 'Gas LPG',
                'is_pupuk_subsidi' => $p['kategori'] === 'Pupuk Subsidi',
                'harga_beli' => $p['harga_beli'],
                'harga_jual' => $p['harga_jual'],
                'stok_gudang' => 0,
                'stok_jual' => $p['stok_awal'],
                'stok_kritis' => $p['stok_minimum'],
                'is_active' => true,
            ]);

            if ((float) $p['stok_awal'] > 0) {
                StockMovement::recordSafe([
                    'product_id' => $product->id,
                    'movement_type' => 'stok_awal_master',
                    'direction' => 'in',
                    'location' => 'etalase',
                    'qty' => (float) $p['stok_awal'],
                    'qty_before_gudang' => 0,
                    'qty_after_gudang' => 0,
                    'qty_before_jual' => 0,
                    'qty_after_jual' => (float) $p['stok_awal'],
                    'description' => 'Stok awal dari Import Excel Master Barang',
                    'occurred_at' => now(),
                    'created_by' => $actor->id,
                ]);
            }
        } else {
            $oldBeli = (float) ($product->harga_beli ?? 0);
            $oldJual = (float) ($product->harga_jual ?? 0);
            $oldStokJual = (float) ($product->stok_jual ?? 0);
            $curGudang = (float) ($product->stok_gudang ?? 0);

            $catRecord = Product::resolveCategoryRecord($p['kategori']);

            $updateData = [
                'nama' => $p['nama'],
                'sumber_barang' => $p['sumber_barang'],
                'product_category_id' => $catRecord?->id,
                'kategori' => $catRecord?->nama ?: $p['kategori'],
                'unit_id' => $unitId,
                'harga_beli' => $p['harga_beli'],
                'harga_jual' => $p['harga_jual'],
                'stok_kritis' => $p['stok_minimum'],
            ];
            if ($p['keterangan'] !== '') {
                $updateData['keterangan_kemasan'] = $p['keterangan'];
            }
            if ($p['stok_awal'] > 0) {
                $updateData['stok_jual'] = $p['stok_awal'];
            }
            if (! empty($p['tanggal_kedaluwarsa'])) {
                $updateData['tanpa_kadaluarsa'] = false;
            }
            $product->update($updateData);

            if ($p['stok_awal'] > 0 && abs((float) $p['stok_awal'] - $oldStokJual) > 0.0001) {
                $delta = (float) $p['stok_awal'] - $oldStokJual;
                StockMovement::recordSafe([
                    'product_id' => $product->id,
                    'movement_type' => 'koreksi_master',
                    'direction' => $delta > 0 ? 'in' : 'out',
                    'location' => 'etalase',
                    'qty' => abs($delta),
                    'qty_before_gudang' => $curGudang,
                    'qty_after_gudang' => $curGudang,
                    'qty_before_jual' => $oldStokJual,
                    'qty_after_jual' => (float) $p['stok_awal'],
                    'description' => 'Penyesuaian stok Etalase POS via Upsert Import Excel Master Barang',
                    'occurred_at' => now(),
                    'created_by' => $actor->id,
                ]);
            }

            if ($oldBeli !== (float) $p['harga_beli'] || $oldJual !== (float) $p['harga_jual']) {
                ProductPriceHistory::create([
                    'product_id' => $product->id,
                    'harga_beli_lama' => $oldBeli,
                    'harga_beli_baru' => $p['harga_beli'],
                    'harga_jual_lama' => $oldJual,
                    'harga_jual_baru' => $p['harga_jual'],
                    'changed_by' => $actor->id,
                    'catatan' => 'Import Excel Master Barang',
                ]);
            }
        }

        // Create batch record when expiry date & positive stock provided
        if (! empty($p['tanggal_kedaluwarsa']) && (float) $p['stok_awal'] > 0) {
            ProductBatch::create([
                'product_id' => $product->id,
                'kode_batch' => 'IMP-' . now('Asia/Jakarta')->format('Ymd') . '-' . $product->id . '-' . Str::upper(Str::random(3)),
                'expired_date' => $p['tanggal_kedaluwarsa'],
                'qty_awal' => $p['stok_awal'],
                'qty_sisa' => $p['stok_awal'],
                'notes' => 'Stok awal via Import Excel',
                'created_by' => $actor->id,
            ]);
        }

        return "{$product->nama} (SKU: {$product->sku})";
    }

    private function persistWargaRow(array $row): string
    {
        $w = $row['payload'];
        $customer = ! empty($row['existing_id']) ? Customer::find($row['existing_id']) : null;
        if (! $customer) {
            $customer = new Customer();
        }

        $customer->nik_encrypted = $this->crypto->encrypt($w['nik']);
        $customer->nik_hash = $this->crypto->hash($w['nik']);
        $customer->nik_masked = $this->crypto->mask($w['nik']);

        if (! empty($w['no_kk'])) {
            $cleanKk = preg_replace('/\D+/', '', (string) $w['no_kk']) ?: trim((string) $w['no_kk']);
            $customer->kk_encrypted = $this->crypto->encrypt($w['no_kk']);
            $customer->kk_hash = $this->crypto->hash($cleanKk);
            $customer->kk_masked = $this->crypto->mask($w['no_kk']);
        }

        $customer->fill([
            'nama_lengkap' => $w['nama_lengkap'],
            'asal_wilayah' => $w['asal_wilayah'],
            'rt' => $w['rt'] ?? null,
            'rw' => $w['rw'] ?? null,
            'no_whatsapp' => $w['no_whatsapp'],
            'alamat_singkat' => $w['alamat_singkat'],
            'is_anggota_koperasi' => $w['is_anggota_koperasi'],
            'is_petani_erdkk' => $w['is_petani_erdkk'],
            'is_active' => $w['is_active'],
        ])->save();

        return "{$customer->nama_lengkap} ({$customer->asal_wilayah}, NIK: {$customer->nik_masked})";
    }

    // =========================================================================
    // LOG GENERATION & SMALL UTILITIES
    // =========================================================================

    private function writeImportLogFile(
        string $type,
        string $sourceFilename,
        string $mode,
        User $actor,
        int $totalRows,
        int $inserted,
        int $updated,
        int $skipped,
        array $entries
    ): string {
        $dir = self::logDirectory();
        File::ensureDirectoryExists($dir);

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');
        $filename = "import_{$type}_{$timestamp}_" . Str::lower(Str::random(4)) . '.txt';
        $modeLabel = $mode === 'upsert'
            ? 'Perbarui data jika Kode/NIK sudah ada (Upsert)'
            : 'Lewati jika Kode/NIK sudah ada (Insert Only)';

        $lines = [
            '======================================================================',
            'LAPORAN HASIL IMPORT EXCEL KDKMP - MASTER ' . strtoupper($type),
            '======================================================================',
            'Waktu Eksekusi   : ' . now('Asia/Jakarta')->format('d-m-Y H:i:s') . ' WIB',
            'Nama File Sumber : ' . $sourceFilename,
            'Petugas / User   : ' . $actor->name . ' (' . $actor->email . ')',
            'Mode Duplikat    : ' . $modeLabel,
            'Total Baris      : ' . $totalRows,
            'Berhasil Masuk   : ' . $inserted,
            'Berhasil Update  : ' . $updated,
            'Gagal / Dilewati : ' . $skipped,
            '----------------------------------------------------------------------',
            'RINCIAN PER BARIS:',
            ...$entries,
            '======================================================================',
        ];

        File::put($dir . '/' . $filename, implode(PHP_EOL, $lines) . PHP_EOL);

        return $filename;
    }

    private function previewColumns(string $type): array
    {
        return $type === self::TYPE_BARANG
            ? [
                ['key' => 'kode_barcode', 'label' => 'Kode / SKU'],
                ['key' => 'nama_barang', 'label' => 'Nama Barang'],
                ['key' => 'kategori', 'label' => 'Kategori'],
                ['key' => 'sumber_barang', 'label' => 'Sumber'],
                ['key' => 'satuan', 'label' => 'Satuan'],
                ['key' => 'harga_jual', 'label' => 'Harga Jual'],
                ['key' => 'stok_awal', 'label' => 'Stok Awal'],
                ['key' => 'tanggal_kedaluwarsa', 'label' => 'Kedaluwarsa'],
            ]
            : [
                ['key' => 'nama_lengkap', 'label' => 'Nama Lengkap'],
                ['key' => 'jenis_warga', 'label' => 'Jenis Warga'],
                ['key' => 'rt_rw', 'label' => 'RT / RW'],
                ['key' => 'nik', 'label' => 'NIK'],
                ['key' => 'no_kk', 'label' => 'No. KK'],
                ['key' => 'no_hp', 'label' => 'No. HP'],
                ['key' => 'alamat', 'label' => 'Alamat'],
                ['key' => 'kategori_penerima', 'label' => 'Kategori'],
                ['key' => 'status_aktif', 'label' => 'Status'],
            ];
    }

    private function resolveProductCategory(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        $lower = strtolower($raw);
        foreach (Product::categoryNames(false) as $cat) {
            if (strtolower($cat) === $lower) {
                return $cat;
            }
        }
        foreach (Product::CATEGORIES as $cat) {
            if (strtolower($cat) === $lower) {
                return $cat;
            }
        }
        return match (true) {
            str_contains($lower, 'sembako') || str_contains($lower, 'pangan') => 'Sembako & Pangan',
            str_contains($lower, 'gas') || str_contains($lower, 'lpg') => 'Gas LPG',
            str_contains($lower, 'pupuk') => 'Pupuk Subsidi',
            str_contains($lower, 'umkm') => 'Produk UMKM',
            str_contains($lower, 'minum') || str_contains($lower, 'konsumsi') => 'Minuman & Konsumsi',
            str_contains($lower, 'tani') || str_contains($lower, 'saprotan') => 'Pertanian & Saprotan',
            str_contains($lower, 'bersih') || str_contains($lower, 'rumah') => 'Kebersihan & Rumah Tangga',
            str_contains($lower, 'lain') => 'Lainnya',
            default => null,
        };
    }

    private function parseNumeric(string $raw): ?float
    {
        if ($raw === '') {
            return null;
        }
        $clean = preg_replace('/rp\.?\s*/i', '', trim($raw));
        $clean = str_replace(' ', '', $clean);

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        }

        if (! is_numeric($clean)) {
            return null;
        }

        return round((float) $clean, 2);
    }

    private function parseDateString(string $raw): ?string
    {
        if (is_numeric($raw) && (float) $raw > 20000 && (float) $raw < 90000) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $raw)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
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

    private function normalizePhone(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        $digits = preg_replace('/[^\d]/', '', $raw);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0' . $digits;
        }

        return $digits;
    }

    private function combineAlamat(string $alamat, string $rt, string $rw): string
    {
        $parts = [];
        if ($alamat !== '') {
            $parts[] = $alamat;
        }
        if ($rt !== '' || $rw !== '') {
            $rtPad = $rt !== '' ? str_pad(ltrim($rt, '0') ?: '0', 2, '0', STR_PAD_LEFT) : '-';
            $rwPad = $rw !== '' ? str_pad(ltrim($rw, '0') ?: '0', 2, '0', STR_PAD_LEFT) : '-';
            $rtRwStr = "RT {$rtPad} / RW {$rwPad}";
            if (! preg_match('/\bRT\b/i', $alamat)) {
                $parts[] = $rtRwStr;
            }
        }

        return implode(', ', $parts);
    }

    private function splitRtRwFromAddress(string $alamat): array
    {
        $rt = '';
        $rw = '';
        $clean = $alamat;
        if (preg_match('/,?\s*RT\s*([0-9]+|-)\s*\/\s*RW\s*([0-9]+|-)/i', $alamat, $m)) {
            $rt = $m[1] !== '-' ? $m[1] : '';
            $rw = $m[2] !== '-' ? $m[2] : '';
            $clean = trim(str_replace($m[0], '', $alamat), " ,");
        }

        return [$rt, $rw, $clean];
    }

    private function parseKategoriPenerima(string $raw): array
    {
        $lower = strtolower($raw);
        $isAnggota = str_contains($lower, 'anggota') || str_contains($lower, 'koperasi') || str_contains($lower, 'keduanya');
        $isPetani = str_contains($lower, 'petani') || str_contains($lower, 'erdkk') || str_contains($lower, 'e-rdkk') || str_contains($lower, 'keduanya');

        return [$isAnggota, $isPetani];
    }

    private function generateUniqueProductSku(): string
    {
        return 'BRG-' . now('Asia/Jakarta')->format('ym') . '-' . strtoupper(Str::random(5));
    }
}
