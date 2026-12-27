<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RackDisplayExport
{
    public function __construct(
        protected Collection $items,
        protected string $filterSummary = 'Semua Rak • Semua Sisi • Semua Tingkat',
        protected string $exportedAt = ''
    ) {}

    public function download(string $filename)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('SO Rak Display');

        $coopName = strtoupper((string) kdkmp_setting('gerai_name', 'KDKMP Monitoring'));
        $coopAddress = (string) (kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai', '-'));
        $printedAt = $this->exportedAt ?: now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        // Kop Header
        $sheet->mergeCells('A1:O1');
        $sheet->setCellValue('A1', $coopName.' — KERTAS KERJA STOCK OPNAME BARANG DISPLAY RAK');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF134E5E');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:O2');
        $sheet->setCellValue('A2', $coopAddress.' | Filter: '.$this->filterSummary.' | Dicetak: '.$printedAt);
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setARGB('FF475569');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'No',
            'Kode Rak',
            'Nama Rak',
            'Sisi',
            'Tingkat',
            'Kode Barcode / SKU',
            'Nama Barang',
            'Satuan & Kemasan',
            'Harga Jual (Rp)',
            'Exp. Terdekat (FEFO)',
            'Stok Sistem',
            'Stok Fisik (Lokasi Ini)',
            'Total Fisik Display',
            'Selisih (Total Fisik - Sistem)',
            'Keterangan Multi-Lokasi',
        ];

        $headerRow = 4;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:O{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $firstDataRow = 5;
        $rowsByProduct = [];
        foreach ($this->items->values() as $idx => $entry) {
            $pid = $entry['item']->product_id;
            $rowsByProduct[$pid][] = $firstDataRow + $idx;
        }

        $row = $firstDataRow;
        foreach ($this->items->values() as $idx => $entry) {
            $item = $entry['item'];
            $product = $item->product;
            $rack = $item->rack;
            $unitName = $product?->unit?->nama ?? '-';
            $kemasan = $unitName;
            if (! empty($product?->keterangan_kemasan)) {
                $kemasan .= ' ('.$product->keterangan_kemasan.')';
            }

            $codeStr = collect([$product?->barcode, $product?->sku])->filter()->unique()->implode(' / ');
            $sameProdRows = $rowsByProduct[$item->product_id] ?? [$row];
            if (count($sameProdRows) > 1) {
                $cellRefs = implode(',', array_map(fn (int $r) => "L{$r}", $sameProdRows));
                $totalFormula = "=IF(COUNT({$cellRefs})=0,\"\",SUM({$cellRefs}))";
            } else {
                $totalFormula = "=IF(ISBLANK(L{$row}),\"\",L{$row})";
            }
            $diffFormula = "=IF(M{$row}=\"\",\"\",M{$row}-K{$row})";

            $allLocs = $entry['all_locations'] ?? [];
            if (count($allLocs) > 1) {
                $others = collect($allLocs)
                    ->filter(fn ($l) => (int) $l['id'] !== (int) $item->id)
                    ->pluck('label')
                    ->implode('; ');
                $locNote = 'Multi-lokasi ('.count($allLocs).' rak) | Lainnya: '.$others;
            } else {
                $locNote = 'Lokasi Tunggal';
            }

            $sheet->fromArray([
                $idx + 1,
                $rack?->code ?? '-',
                $rack?->name ?? '-',
                'Sisi '.$item->side,
                'Tingkat '.$item->level_number,
                '',
                strtoupper((string) ($product?->nama ?? '-')),
                $kemasan,
                (float) ($product?->harga_jual ?? 0),
                $entry['nearest_exp_label'] ?? '-',
                (float) ($product?->stok_jual ?? 0),
                null,
                $totalFormula,
                $diffFormula,
                $locNote,
            ], null, "A{$row}");
            $sheet->setCellValueExplicit("F{$row}", $codeStr !== '' ? $codeStr : '-', DataType::TYPE_STRING);

            $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("K{$row}:N{$row}")->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("K{$row}:N{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Highlight fillable Stok Fisik cell softly
            $sheet->getStyle("L{$row}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFFFFBEB');

            if (count($allLocs) > 1) {
                $sheet->getStyle("O{$row}")->getFont()->getColor()->setARGB('FF134E5E');
            }

            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->getStyle("A{$headerRow}:O{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $widths = [
            'A' => 6,
            'B' => 12,
            'C' => 22,
            'D' => 9,
            'E' => 11,
            'F' => 22,
            'G' => 32,
            'H' => 24,
            'I' => 16,
            'J' => 18,
            'K' => 14,
            'L' => 16,
            'M' => 16,
            'N' => 18,
            'O' => 36,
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
