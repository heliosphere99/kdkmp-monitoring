<?php

namespace App\Services;

use App\Models\Umkm;
use App\Models\UmkmChallenge;
use App\Models\UmkmClassification;
use App\Models\UmkmPartnershipType;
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
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class UmkmExcelService
{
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
        $rows = Umkm::query()
            ->with(['classification', 'partnershipType', 'challenge'])
            ->applyFilters($request->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status']))
            ->orderBy('business_name')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data UMKM Desa');

        $headers = [
            'No',
            'Nama Usaha / Brand',
            'Nama Pemilik',
            'NIK Pemilik',
            'No. WhatsApp',
            'Klasifikasi Usaha',
            'Jenis Kemitraan KDKMP',
            'Kendala / Pembinaan',
            'Produk Utama & Kisaran Harga',
            'Kapasitas Produksi',
            'Tahun Berdiri',
            'Tenaga Kerja',
            'Provinsi',
            'Kabupaten / Kota',
            'Kecamatan',
            'Desa / Kelurahan',
            'Detail Alamat (Jl/Dusun/RT/RW)',
            'Link Google Maps',
            'Status NIB',
            'Nomor NIB',
            'Status Halal',
            'Nomor Halal',
            'Status PIRT / BPOM',
            'Nomor PIRT / BPOM',
            'NPWP',
            'Status Aktif',
            'Catatan Pembinaan',
        ];

        foreach ($headers as $idx => $title) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $title);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $stringCols = [4, 5, 20, 22, 24];
        $rowNum = 2;
        foreach ($rows as $i => $u) {
            $values = [
                $i + 1,
                $u->business_name,
                $u->owner_name,
                (string) ($u->nik ?? ''),
                (string) ($u->whatsapp ?? ''),
                $u->classification?->name ?? '-',
                $u->partnershipType?->name ?? '-',
                $u->challenge?->name ?? '-',
                $u->main_products,
                (string) ($u->production_capacity ?? ''),
                $u->established_year ? (int) $u->established_year : '',
                (int) $u->employees_count,
                (string) ($u->province_name ?? ''),
                (string) ($u->regency_name ?? ''),
                (string) ($u->district_name ?? ''),
                (string) ($u->village_name ?? ''),
                (string) $u->address_detail,
                (string) ($u->maps_url ?? ''),
                Umkm::LEGAL_STATUSES[$u->nib_status] ?? $u->nib_status,
                (string) ($u->nib_number ?? ''),
                Umkm::LEGAL_STATUSES[$u->halal_status] ?? $u->halal_status,
                (string) ($u->halal_number ?? ''),
                Umkm::LEGAL_STATUSES[$u->pirt_bpom_status] ?? $u->pirt_bpom_status,
                (string) ($u->pirt_bpom_number ?? ''),
                $u->has_npwp ? 'Ya' : 'Tidak',
                $u->is_active ? 'Aktif' : 'Non-Aktif',
                (string) ($u->notes ?? ''),
            ];

            foreach ($values as $cIdx => $val) {
                $colNum = $cIdx + 1;
                $col = Coordinate::stringFromColumnIndex($colNum);
                if (in_array($colNum, $stringCols, true)) {
                    $sheet->setCellValueExplicit("{$col}{$rowNum}", (string) $val, DataType::TYPE_STRING);
                    $sheet->getStyle("{$col}{$rowNum}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                } else {
                    $sheet->setCellValue("{$col}{$rowNum}", $val);
                }
            }
            $rowNum++;
        }

        if ($rowNum > 2) {
            $sheet->getStyle('A1:'.$lastCol.($rowNum - 1))->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
            ]);
        }

        foreach (range(1, count($headers)) as $colIdx) {
            $col = Coordinate::stringFromColumnIndex($colIdx);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function buildTemplateSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import UMKM');

        $headers = [
            ['label' => 'nama_usaha*', 'required' => true],
            ['label' => 'nama_pemilik*', 'required' => true],
            ['label' => 'nik', 'required' => false],
            ['label' => 'no_whatsapp', 'required' => false],
            ['label' => 'klasifikasi_usaha*', 'required' => true],
            ['label' => 'jenis_kemitraan', 'required' => false],
            ['label' => 'kendala_pembinaan', 'required' => false],
            ['label' => 'produk_utama*', 'required' => true],
            ['label' => 'kapasitas_produksi', 'required' => false],
            ['label' => 'tahun_berdiri', 'required' => false],
            ['label' => 'jumlah_pekerja', 'required' => false],
            ['label' => 'provinsi', 'required' => false],
            ['label' => 'kabupaten_kota', 'required' => false],
            ['label' => 'kecamatan', 'required' => false],
            ['label' => 'desa_kelurahan', 'required' => false],
            ['label' => 'detail_alamat*', 'required' => true],
            ['label' => 'link_maps', 'required' => false],
            ['label' => 'status_nib', 'required' => false],
            ['label' => 'nomor_nib', 'required' => false],
            ['label' => 'status_halal', 'required' => false],
            ['label' => 'nomor_halal', 'required' => false],
            ['label' => 'status_pirt_bpom', 'required' => false],
            ['label' => 'nomor_pirt_bpom', 'required' => false],
            ['label' => 'npwp', 'required' => false],
            ['label' => 'catatan', 'required' => false],
        ];

        $firstClassification = UmkmClassification::where('is_active', true)->orderBy('id')->value('name')
            ?? 'Kuliner & Makanan Olahan';
        $firstPartnership = UmkmPartnershipType::where('is_active', true)->orderBy('id')->value('name')
            ?? 'Titip Jual / Konsinyasi di Gerai';
        $firstChallenge = UmkmChallenge::where('is_active', true)->orderBy('id')->value('name')
            ?? 'Kemasan & Branding Produk';

        foreach ($headers as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $h['label']);
            $sheet->getStyle("{$col}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $h['required'] ? 'B91C1C' : '134E5E'],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }
        $sheet->getRowDimension(1)->setRowHeight(26);

        $example = [
            'Keripik Tempe Berkah',
            'Siti Aminah',
            '3328014502880001',
            '085612345678',
            $firstClassification,
            $firstPartnership,
            $firstChallenge,
            'Keripik Tempe 100gr (Rp 10.000/bks), Rempeyek Kacang (Rp 12.000/bks)',
            '150 bungkus / minggu',
            '2021',
            '3',
            'JAWA TENGAH',
            'KABUPATEN TEGAL',
            'DUKUHTURI',
            'LAWATAN',
            'Jl. Raya Lawatan No. 12, RT 002/RW 003',
            'https://maps.google.com/?q=-6.8901,109.1202',
            'punya',
            '1234567890123',
            'proses',
            '',
            'punya',
            'P-IRT 2153328010012-27',
            'Ya',
            'Produk siap masuk rak konsinyasi gerai KDKMP',
        ];

        foreach ($example as $idx => $val) {
            $colNum = $idx + 1;
            $col = Coordinate::stringFromColumnIndex($colNum);
            if (in_array($colNum, [3, 4, 19, 21, 23], true)) {
                $sheet->setCellValueExplicit("{$col}2", (string) $val, DataType::TYPE_STRING);
                $sheet->getStyle("{$col}2")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            } else {
                $sheet->setCellValue("{$col}2", $val);
            }
        }

        foreach (range(1, count($headers)) as $colIdx) {
            $col = Coordinate::stringFromColumnIndex($colIdx);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Panduan & Daftar Referensi Aktif
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Panduan & Referensi');
        $guide->setCellValue('A1', 'PANDUAN PENGISIAN IMPORT DATA UMKM DESA');
        $guide->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $rules = [
            ['Kolom', 'Status', 'Keterangan & Format'],
            ['nama_usaha*', 'WAJIB', 'Nama usaha atau brand UMKM.'],
            ['nama_pemilik*', 'WAJIB', 'Nama lengkap pemilik usaha.'],
            ['nik', 'Opsional', '16 digit angka NIK pemilik (simpan sebagai teks agar tidak berubah menjadi E+15).'],
            ['no_whatsapp', 'Opsional', 'Nomor HP/WA aktif (awalan 08 atau 62).'],
            ['klasifikasi_usaha*', 'WAJIB', 'Harus sesuai dengan daftar Klasifikasi Usaha aktif di sebelah kanan.'],
            ['jenis_kemitraan', 'Opsional', 'Pilih dari daftar Jenis Kemitraan KDKMP di sebelah kanan.'],
            ['kendala_pembinaan', 'Opsional', 'Pilih dari daftar Kendala / Pembinaan di sebelah kanan.'],
            ['produk_utama*', 'WAJIB', 'Daftar produk unggulan, satuan, dan kisaran harga jual.'],
            ['detail_alamat*', 'WAJIB', 'Alamat jalan, dusun, RT/RW lokasi usaha.'],
            ['status_nib / status_halal / status_pirt_bpom', 'Opsional', 'Isi: punya, proses, atau belum (default: belum).'],
            ['npwp', 'Opsional', 'Isi: Ya atau Tidak (default: Tidak).'],
        ];

        $r = 3;
        foreach ($rules as $row) {
            $guide->setCellValue("A{$r}", $row[0]);
            $guide->setCellValue("B{$r}", $row[1]);
            $guide->setCellValue("C{$r}", $row[2]);
            if ($r === 3) {
                $guide->getStyle('A3:C3')->getFont()->setBold(true);
            }
            $r++;
        }

        $guide->setCellValue('E3', 'Klasifikasi Usaha Aktif');
        $guide->setCellValue('F3', 'Jenis Kemitraan Aktif');
        $guide->setCellValue('G3', 'Kendala / Pembinaan Aktif');
        $guide->getStyle('E3:G3')->getFont()->setBold(true);

        $clsNames = UmkmClassification::where('is_active', true)->orderBy('name')->pluck('name')->all();
        $partNames = UmkmPartnershipType::where('is_active', true)->orderBy('name')->pluck('name')->all();
        $chalNames = UmkmChallenge::where('is_active', true)->orderBy('name')->pluck('name')->all();
        $maxRef = max(count($clsNames), count($partNames), count($chalNames));

        for ($i = 0; $i < $maxRef; $i++) {
            $rowIdx = 4 + $i;
            if (isset($clsNames[$i])) {
                $guide->setCellValue("E{$rowIdx}", $clsNames[$i]);
            }
            if (isset($partNames[$i])) {
                $guide->setCellValue("F{$rowIdx}", $partNames[$i]);
            }
            if (isset($chalNames[$i])) {
                $guide->setCellValue("G{$rowIdx}", $chalNames[$i]);
            }
        }

        foreach (['A', 'B', 'C', 'E', 'F', 'G'] as $col) {
            $guide->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Tahap 1 Import: Baca & validasi seluruh baris .xlsx tanpa menyentuh database.
     */
    public function parseAndValidateUpload(UploadedFile $file, string $mode): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 2) {
            throw new \InvalidArgumentException('File Excel tidak memiliki baris data (minimal ada header pada baris 1 dan data mulai baris 2).');
        }

        $headerMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $rawHeader = trim((string) $sheet->getCell("{$colLetter}1")->getFormattedValue());
            if ($rawHeader === '') {
                continue;
            }
            $norm = $this->normalizeHeader($rawHeader);
            if ($norm !== '') {
                $headerMap[$norm] = $col;
            }
        }

        $classifications = UmkmClassification::query()->get()->keyBy(fn ($c) => mb_strtolower(trim($c->name)));
        $partnerships = UmkmPartnershipType::query()->get()->keyBy(fn ($c) => mb_strtolower(trim($c->name)));
        $challenges = UmkmChallenge::query()->get()->keyBy(fn ($c) => mb_strtolower(trim($c->name)));

        $existingByNik = Umkm::query()->whereNotNull('nik')->where('nik', '!=', '')->get()->keyBy('nik');
        $existingByComposite = Umkm::query()->get()->keyBy(fn ($u) => $this->compositeKey($u->business_name, $u->owner_name));

        $seenNiks = [];
        $seenComposites = [];
        $rows = [];
        $summary = ['total' => 0, 'new' => 0, 'update' => 0, 'error' => 0];

        $getVal = static function (int $rowNum, array $aliases) use ($sheet, $headerMap): string {
            foreach ($aliases as $alias) {
                if (isset($headerMap[$alias])) {
                    $col = Coordinate::stringFromColumnIndex($headerMap[$alias]);

                    return trim((string) $sheet->getCell("{$col}{$rowNum}")->getFormattedValue());
                }
            }

            return '';
        };

        for ($r = 2; $r <= $highestRow; $r++) {
            $businessName = $getVal($r, ['nama_usaha', 'business_name', 'nama_umkm', 'nama_usaha_brand']);
            $ownerName = $getVal($r, ['nama_pemilik', 'owner_name', 'pemilik']);
            $nikRaw = $getVal($r, ['nik', 'nik_pemilik']);
            $waRaw = $getVal($r, ['no_whatsapp', 'whatsapp', 'no_hp', 'hp', 'telepon']);
            $clsRaw = $getVal($r, ['klasifikasi_usaha', 'klasifikasi', 'sektor_usaha', 'classification']);
            $partRaw = $getVal($r, ['jenis_kemitraan', 'kemitraan', 'jenis_kemitraan_kdkmp', 'partnership_type']);
            $chalRaw = $getVal($r, ['kendala_pembinaan', 'kendala', 'kendala_kebutuhan_pembinaan', 'challenge']);
            $mainProducts = $getVal($r, ['produk_utama', 'main_products', 'produk', 'produk_utama_kisaran_harga']);
            $capacity = $getVal($r, ['kapasitas_produksi', 'production_capacity']);
            $yearRaw = $getVal($r, ['tahun_berdiri', 'established_year']);
            $empRaw = $getVal($r, ['jumlah_pekerja', 'tenaga_kerja', 'employees_count']);
            $provName = $getVal($r, ['provinsi', 'province_name']);
            $regName = $getVal($r, ['kabupaten_kota', 'kabupaten', 'kota', 'regency_name']);
            $distName = $getVal($r, ['kecamatan', 'district_name']);
            $villName = $getVal($r, ['desa_kelurahan', 'desa', 'kelurahan', 'village_name']);
            $addressDetail = $getVal($r, ['detail_alamat', 'alamat', 'address_detail', 'detail_alamat_jldusunrtrw']);
            $mapsUrl = $getVal($r, ['link_maps', 'link_google_maps', 'maps_url']);
            $nibStatusRaw = $getVal($r, ['status_nib', 'nib_status']);
            $nibNumber = $getVal($r, ['nomor_nib', 'nib_number']);
            $halalStatusRaw = $getVal($r, ['status_halal', 'halal_status']);
            $halalNumber = $getVal($r, ['nomor_halal', 'halal_number']);
            $pirtStatusRaw = $getVal($r, ['status_pirt_bpom', 'status_pirt', 'pirt_bpom_status']);
            $pirtNumber = $getVal($r, ['nomor_pirt_bpom', 'nomor_pirt', 'pirt_bpom_number']);
            $npwpRaw = $getVal($r, ['npwp', 'has_npwp']);
            $notes = $getVal($r, ['catatan', 'catatan_pembinaan', 'notes']);

            if ($businessName === '' && $ownerName === '' && $clsRaw === '' && $mainProducts === '' && $addressDetail === '') {
                continue;
            }

            $summary['total']++;
            $errors = [];

            if ($businessName === '') {
                $errors[] = 'Kolom nama_usaha wajib diisi';
            }
            if ($ownerName === '') {
                $errors[] = 'Kolom nama_pemilik wajib diisi';
            }
            if ($mainProducts === '') {
                $errors[] = 'Kolom produk_utama wajib diisi';
            }
            if ($addressDetail === '') {
                $errors[] = 'Kolom detail_alamat wajib diisi';
            }

            $nikClean = preg_replace('/\D+/', '', $nikRaw);
            if ($nikClean !== '' && strlen($nikClean) !== 16) {
                $errors[] = "NIK '{$nikRaw}' harus tepat 16 digit angka";
            }

            $clsModel = $clsRaw !== '' ? $classifications->get(mb_strtolower($clsRaw)) : null;
            if ($clsRaw === '') {
                $errors[] = 'Kolom klasifikasi_usaha wajib diisi';
            } elseif (! $clsModel) {
                $errors[] = "Klasifikasi '{$clsRaw}' tidak ditemukan pada Master Klasifikasi UMKM";
            }

            $partModel = null;
            if ($partRaw !== '' && $partRaw !== '-') {
                $partModel = $partnerships->get(mb_strtolower($partRaw));
                if (! $partModel) {
                    $errors[] = "Jenis kemitraan '{$partRaw}' tidak ditemukan pada Master Referensi";
                }
            }

            $chalModel = null;
            if ($chalRaw !== '' && $chalRaw !== '-') {
                $chalModel = $challenges->get(mb_strtolower($chalRaw));
                if (! $chalModel) {
                    $errors[] = "Kategori kendala '{$chalRaw}' tidak ditemukan pada Master Referensi";
                }
            }

            $establishedYear = null;
            if ($yearRaw !== '') {
                $yrInt = (int) preg_replace('/\D+/', '', $yearRaw);
                if ($yrInt < 1945 || $yrInt > (int) date('Y') + 1) {
                    $errors[] = "Tahun berdiri '{$yearRaw}' tidak valid";
                } else {
                    $establishedYear = $yrInt;
                }
            }

            $employeesCount = 1;
            if ($empRaw !== '') {
                $empInt = (int) preg_replace('/\D+/', '', $empRaw);
                $employeesCount = max(1, $empInt);
            }

            $nibStatus = $this->normalizeLegalStatus($nibStatusRaw);
            $halalStatus = $this->normalizeLegalStatus($halalStatusRaw);
            $pirtStatus = $this->normalizeLegalStatus($pirtStatusRaw);
            $hasNpwp = in_array(mb_strtolower($npwpRaw), ['ya', 'iya', 'yes', '1', 'true', 'punya', 'ada'], true);

            $composite = $this->compositeKey($businessName, $ownerName);
            $existing = null;
            if ($nikClean !== '' && strlen($nikClean) === 16) {
                if (isset($seenNiks[$nikClean])) {
                    $errors[] = "Duplikat NIK '{$nikClean}' di dalam file Excel";
                }
                $seenNiks[$nikClean] = true;
                $existing = $existingByNik->get($nikClean);
            }
            if ($businessName !== '' && $ownerName !== '') {
                if (isset($seenComposites[$composite])) {
                    $errors[] = "Duplikat nama usaha & pemilik '{$businessName}' di dalam file Excel";
                }
                $seenComposites[$composite] = true;
                $existing = $existing ?? $existingByComposite->get($composite);
            }

            $action = 'new';
            $statusLabel = 'Valid - Data Baru';
            if ($existing) {
                if ($mode === 'insert_only') {
                    $errors[] = "UMKM '{$businessName}' sudah terdaftar (mode Insert Baru Saja)";
                } else {
                    $action = 'update';
                    $statusLabel = 'Valid - Update Data Lama';
                }
            }

            $isValid = empty($errors);
            if (! $isValid) {
                $action = 'error';
                $statusLabel = 'Error: '.implode('; ', $errors);
                $summary['error']++;
            } elseif ($action === 'update') {
                $summary['update']++;
            } else {
                $summary['new']++;
            }

            $rows[] = [
                'excel_row' => $r,
                'valid' => $isValid,
                'action' => $action,
                'status_label' => $statusLabel,
                'errors' => $errors,
                'existing_id' => $existing?->id,
                'payload' => [
                    'business_name' => $businessName,
                    'owner_name' => $ownerName,
                    'nik' => $nikClean !== '' ? $nikClean : null,
                    'whatsapp' => $this->normalizeWhatsapp($waRaw),
                    'classification_id' => $clsModel?->id,
                    'classification_name' => $clsModel?->name ?? $clsRaw,
                    'partnership_type_id' => $partModel?->id,
                    'partnership_name' => $partModel?->name ?? ($partRaw ?: '-'),
                    'challenge_id' => $chalModel?->id,
                    'challenge_name' => $chalModel?->name ?? ($chalRaw ?: '-'),
                    'main_products' => $mainProducts,
                    'production_capacity' => $capacity !== '' ? $capacity : null,
                    'established_year' => $establishedYear,
                    'employees_count' => $employeesCount,
                    'province_name' => $provName !== '' ? $provName : null,
                    'regency_name' => $regName !== '' ? $regName : null,
                    'district_name' => $distName !== '' ? $distName : null,
                    'village_name' => $villName !== '' ? $villName : null,
                    'address_detail' => $addressDetail,
                    'maps_url' => $mapsUrl !== '' ? $mapsUrl : null,
                    'nib_status' => $nibStatus,
                    'nib_number' => $nibNumber !== '' ? $nibNumber : null,
                    'halal_status' => $halalStatus,
                    'halal_number' => $halalNumber !== '' ? $halalNumber : null,
                    'pirt_bpom_status' => $pirtStatus,
                    'pirt_bpom_number' => $pirtNumber !== '' ? $pirtNumber : null,
                    'has_npwp' => $hasNpwp,
                    'notes' => $notes !== '' ? $notes : null,
                ],
            ];
        }

        return [
            'mode' => $mode,
            'filename' => $file->getClientOriginalName(),
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    /**
     * Tahap 2 Import: Simpan baris valid ke database dalam transaksi & buat log.txt.
     */
    public function commitPreview(array $preview, bool $skipErrors, User $actor): array
    {
        $rows = (array) ($preview['rows'] ?? []);
        $invalidRows = array_values(array_filter($rows, fn ($r) => empty($r['valid'])));
        if (! $skipErrors && ! empty($invalidRows)) {
            throw new \InvalidArgumentException('Terdapat '.count($invalidRows).' baris error. Centang opsi lewati baris error atau perbaiki file Excel Anda.');
        }

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $successLogs = [];
        $errorLogs = [];

        DB::transaction(function () use ($rows, $actor, &$inserted, &$updated, &$skipped, &$successLogs, &$errorLogs) {
            foreach ($rows as $row) {
                $rNum = (int) ($row['excel_row'] ?? 0);
                $p = (array) ($row['payload'] ?? []);
                if (empty($row['valid'])) {
                    $skipped++;
                    $errorLogs[] = "[BARIS {$rNum}] GAGAL ({$p['business_name']}): ".implode('; ', (array) ($row['errors'] ?? []));
                    continue;
                }

                $attrs = [
                    'business_name' => $p['business_name'],
                    'owner_name' => $p['owner_name'],
                    'nik' => $p['nik'],
                    'whatsapp' => $p['whatsapp'],
                    'classification_id' => $p['classification_id'],
                    'partnership_type_id' => $p['partnership_type_id'],
                    'challenge_id' => $p['challenge_id'],
                    'main_products' => $p['main_products'],
                    'production_capacity' => $p['production_capacity'],
                    'established_year' => $p['established_year'],
                    'employees_count' => $p['employees_count'],
                    'province_name' => $p['province_name'],
                    'regency_name' => $p['regency_name'],
                    'district_name' => $p['district_name'],
                    'village_name' => $p['village_name'],
                    'address_detail' => $p['address_detail'],
                    'maps_url' => $p['maps_url'],
                    'nib_status' => $p['nib_status'],
                    'nib_number' => $p['nib_number'],
                    'halal_status' => $p['halal_status'],
                    'halal_number' => $p['halal_number'],
                    'pirt_bpom_status' => $p['pirt_bpom_status'],
                    'pirt_bpom_number' => $p['pirt_bpom_number'],
                    'has_npwp' => (bool) ($p['has_npwp'] ?? false),
                    'notes' => $p['notes'],
                ];

                if (! empty($row['existing_id'])) {
                    $umkm = Umkm::find($row['existing_id']);
                    if ($umkm) {
                        $umkm->update($attrs);
                        $updated++;
                        $successLogs[] = "[BARIS {$rNum}] DIPERBARUI: {$umkm->business_name} (Pemilik: {$umkm->owner_name})";
                        continue;
                    }
                }

                $attrs['is_active'] = true;
                $attrs['created_by'] = $actor->id;
                $created = Umkm::create($attrs);
                $inserted++;
                $successLogs[] = "[BARIS {$rNum}] DITAMBAHKAN: {$created->business_name} (Pemilik: {$created->owner_name})";
            }
        });

        $logFilename = 'import_umkm_'.now('Asia/Jakarta')->format('Ymd_His').'_'.Str::random(4).'.txt';
        $logDir = storage_path('app/import_logs');
        File::ensureDirectoryExists($logDir);

        $lines = [
            '============================================================',
            'LAPORAN HASIL IMPORT DATA UMKM DESA - KDKMP MONITORING',
            '============================================================',
            'Waktu Eksekusi : '.now('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
            'File Sumber    : '.($preview['filename'] ?? '-'),
            'Mode Import    : '.(($preview['mode'] ?? '') === 'upsert' ? 'Upsert (Perbarui jika sudah ada)' : 'Insert Baru Saja'),
            'Eksekutor      : '.$actor->name.' ('.$actor->role_jabatan.')',
            '------------------------------------------------------------',
            'Total Baris Dibaca   : '.(int) ($preview['summary']['total'] ?? 0),
            'Berhasil Ditambahkan : '.$inserted,
            'Berhasil Diperbarui  : '.$updated,
            'Dilewati / Gagal     : '.$skipped,
            '============================================================',
            '',
            '--- RINCIAN BERHASIL ---',
            ...(empty($successLogs) ? ['(Tidak ada baris yang berhasil disimpan)'] : $successLogs),
            '',
            '--- RINCIAN GAGAL / DILEWATI ---',
            ...(empty($errorLogs) ? ['(Tidak ada baris yang gagal)'] : $errorLogs),
        ];

        File::put($logDir.'/'.$logFilename, implode("\n", $lines));

        ActivityLogger::log(
            'IMPORT_UMKM',
            'Data UMKM Desa',
            "Import Excel UMKM selesai (+{$inserted} baru, ~{$updated} update, {$skipped} dilewati) dari ".($preview['filename'] ?? '-'),
            $actor
        );

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'log_filename' => $logFilename,
        ];
    }

    private function normalizeHeader(string $raw): string
    {
        $clean = str_replace(['*', '(', ')', '/', '-', '.'], ' ', mb_strtolower(trim($raw)));
        $clean = preg_replace('/\s+/', '_', trim($clean)) ?? '';

        return trim($clean, '_');
    }

    private function normalizeLegalStatus(string $raw): string
    {
        $v = mb_strtolower(trim($raw));
        if (in_array($v, ['punya', 'ada', 'ya', 'sudah', 'terbit', 'aktif'], true)) {
            return 'punya';
        }
        if (in_array($v, ['proses', 'pengajuan', 'dalam proses', 'pending'], true)) {
            return 'proses';
        }

        return 'belum';
    }

    private function normalizeWhatsapp(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', trim($raw));
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }
        if (str_starts_with($digits, '8')) {
            return '0'.$digits;
        }

        return substr($digits, 0, 20);
    }

    private function compositeKey(string $businessName, string $ownerName): string
    {
        return mb_strtolower(trim($businessName)).'|'.mb_strtolower(trim($ownerName));
    }
}
