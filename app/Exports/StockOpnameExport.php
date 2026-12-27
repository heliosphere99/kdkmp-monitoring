<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StockOpnameExport
{
    public function __construct(
        protected Collection $products,
        protected string $filterSummary = 'Semua Produk Aktif',
        protected string $exportedAt = ''
    ) {}

    public function download(string $filename)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Stock Opname');

        $geraiName = strtoupper((string) kdkmp_setting('gerai_name', 'KDKMP Monitoring'));
        $geraiAddress = (string) (kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai', '-'));
        $appName = (string) kdkmp_setting('app_name', 'KDKMP Monitoring');
        $appVersion = kdkmp_app_version();
        $printedAt = $this->exportedAt ?: now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        // Kop Header
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', $geraiName.' — KERTAS KERJA STOCK OPNAME (SEMUA PRODUK AKTIF)');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF134E5E');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A2', $geraiAddress.' | Filter: '.$this->filterSummary.' | Dicetak: '.$printedAt);
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setARGB('FF475569');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'No',
            'Lokasi Rak',
            'Kode Barang',
            'Nama Barang',
            'Kemasan',
            'Harga Jual (Rp)',
            'Stok Sistem (Jual)',
            'Stok Fisik',
            'Selisih (Fisik - Sistem)',
            'Keterangan / Status',
        ];

        $headerRow = 4;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:J{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $row = 5;
        foreach ($this->products->values() as $idx => $product) {
            $rackItems = $product->relationLoaded('rackItems') ? $product->rackItems : collect();
            $hasRack = $rackItems->isNotEmpty();
            $lokasiRak = $hasRack
                ? $rackItems->map(fn ($ri) => ($ri->rack?->name ?? 'Rak').' · Sisi '.$ri->side.' · Tkt '.$ri->level_number)->implode('; ')
                : 'Belum disusun di rak';

            $codeStr = (string) ($product->barcode ?: ($product->sku ?: '-'));
            $unitName = $product->unit?->nama ?? '-';
            $kemasan = $unitName;
            if (! empty($product->keterangan_kemasan)) {
                $kemasan .= ' ('.$product->keterangan_kemasan.')';
            }

            $gudangQty = (float) ($product->stok_gudang ?? 0);
            $gudangFmt = number_format($gudangQty, fmod($gudangQty, 1) !== 0.0 ? 2 : 0, ',', '.');
            $statusLabel = $hasRack ? 'Sudah disusun di rak' : 'Belum disusun di rak';
            $keterangan = "Gudang: {$gudangFmt} {$unitName} | {$statusLabel}";

            $diffFormula = "=IF(ISBLANK(H{$row}),\"\",H{$row}-G{$row})";

            $sheet->fromArray([
                $idx + 1,
                $lokasiRak,
                '',
                strtoupper((string) ($product->nama ?? '-')),
                $kemasan,
                (float) ($product->harga_jual ?? 0),
                (float) ($product->stok_jual ?? 0),
                null,
                $diffFormula,
                $keterangan,
            ], null, "A{$row}");

            $sheet->setCellValueExplicit("C{$row}", $codeStr, DataType::TYPE_STRING);

            $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("G{$row}:I{$row}")->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("B{$row}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("J{$row}")->getAlignment()->setWrapText(true);

            // Highlight fillable Stok Fisik cell
            $sheet->getStyle("H{$row}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFFFFBEB');

            if (! $hasRack) {
                $sheet->getStyle("B{$row}")->getFont()->getColor()->setARGB('FFB45309');
            }

            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->getStyle("A{$headerRow}:J{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $footerRow = $lastDataRow + 2;
        $sheet->mergeCells("A{$footerRow}:J{$footerRow}");
        $sheet->setCellValue("A{$footerRow}", "Dokumen dicetak melalui {$appName} v{$appVersion} • {$printedAt}");
        $sheet->getStyle("A{$footerRow}")->getFont()->setSize(8.5)->setItalic(true)->getColor()->setARGB('FF64748B');

        $widths = [
            'A' => 6,
            'B' => 30,
            'C' => 22,
            'D' => 32,
            'E' => 22,
            'F' => 16,
            'G' => 16,
            'H' => 14,
            'I' => 18,
            'J' => 32,
        ];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
