<?php

namespace App\Exports;

use App\Services\DynamicConfigService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpiredBatchExport
{
    public function __construct(
        private Collection $batches,
        private array $filterSummary,
        private DynamicConfigService $configService,
        private int $thresholdDays,
        private string $timezone
    ) {}

    public function download(string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Batch Kedaluwarsa');

        $kopHeader = (string) $this->configService->get('kop_surat_header', 'KOPERASI DESA/KELURAHAN MERAH PUTIH (KDKMP) DESA LAWATAN');
        $geraiName = (string) $this->configService->get('gerai_name', 'KDKMP Desa Lawatan');
        $alamat = kdkmp_alamat_lengkap();
        $printedAt = format_tanggal_id(Carbon::now($this->timezone), true).' '.kdkmp_tz_label();

        $sheet->mergeCells('A1:L1')->setCellValue('A1', $kopHeader);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF134E5E');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:L2')->setCellValue('A2', "{$geraiName} • {$alamat}");
        $sheet->getStyle('A2')->getFont()->setSize(10);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A3:L3')->setCellValue('A3', 'LAPORAN MONITORING BATCH & TANGGAL KEDALUWARSA BARANG');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(11)->getColor()->setARGB('FF0F172A');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $filterText = empty($this->filterSummary) ? 'Semua Data Batch' : implode(' | ', $this->filterSummary);
        $sheet->mergeCells('A4:L4')->setCellValue('A4', "Filter: {$filterText}  |  Dicetak: {$printedAt}");
        $sheet->getStyle('A4')->getFont()->setItalic(true)->setSize(9)->getColor()->setARGB('FF475569');
        $sheet->getStyle('A4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'No',
            'Kode Barcode/SKU',
            'Nama Barang',
            'Jenis/Kategori',
            'Penyalur',
            'Kode Batch',
            'Tanggal Kedaluwarsa',
            'Sisa Hari',
            'Stok Awal',
            'Sisa Stok',
            'Satuan',
            'Status',
        ];

        $headerRow = 6;
        foreach ($headers as $idx => $label) {
            $col = $idx + 1;
            $sheet->setCellValue([$col, $headerRow], $label);
        }

        $sheet->getStyle("A{$headerRow}:L{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(22);

        $rowNum = $headerRow + 1;
        foreach ($this->batches as $i => $batch) {
            $days = $batch->remainingDays($this->timezone);
            $statusKey = $batch->expiryStatus($this->thresholdDays, $this->timezone);
            $statusLabel = $batch->expiryStatusLabel($this->thresholdDays, $this->timezone);

            $sisaHariText = 'Tanpa Kedaluwarsa';
            if ($days !== null) {
                if ($days < 0) {
                    $sisaHariText = 'Terlewat '.abs($days).' hari';
                } elseif ($days === 0) {
                    $sisaHariText = 'Hari ini (0 hari)';
                } else {
                    $sisaHariText = "{$days} hari lagi";
                }
            }

            $barcodeOrSku = $batch->product?->barcode ?: ($batch->product?->sku ?? '-');
            $supplierName = $batch->supplier?->nama ?? ($batch->stb?->supplier?->nama ?? 'Pencatatan Mandiri');

            $sheet->setCellValue([1, $rowNum], $i + 1);
            $sheet->setCellValueExplicit([2, $rowNum], (string) $barcodeOrSku, DataType::TYPE_STRING);
            $sheet->setCellValue([3, $rowNum], $batch->product?->nama ?? '-');
            $sheet->setCellValue([4, $rowNum], $batch->product?->kategori_display ?? '-');
            $sheet->setCellValue([5, $rowNum], $supplierName);
            $sheet->setCellValueExplicit([6, $rowNum], (string) $batch->kode_batch, DataType::TYPE_STRING);
            $sheet->setCellValue([7, $rowNum], $batch->expired_date ? $batch->expired_date->format('d/m/Y') : '-');
            $sheet->setCellValue([8, $rowNum], $sisaHariText);
            $sheet->setCellValue([9, $rowNum], (int) round((float) $batch->qty_awal));
            $sheet->setCellValue([10, $rowNum], (int) round((float) $batch->qty_sisa));
            $sheet->setCellValue([11, $rowNum], $batch->product?->unit?->nama ?? '-');
            $sheet->setCellValue([12, $rowNum], $statusLabel);

            [$fillColor, $fontColor] = match ($statusKey) {
                'non_expired' => ['FFF1F5F9', 'FF475569'],
                'kadaluwarsa' => ['FFFEE2E2', 'FF991B1B'],
                'mendekati' => ['FFFEF3C7', 'FF92400E'],
                default => ['FFDCFCE7', 'FF166534'],
            };

            $sheet->getStyle("L{$rowNum}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => $fontColor]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $fillColor]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);

            $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$rowNum}:J{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rowNum++;
        }

        $lastRow = max($headerRow, $rowNum - 1);
        $sheet->getStyle("A{$headerRow}:L{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', 'L') as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
