<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TiktokContentExport
{
    public function __construct(
        protected Collection $contents,
        protected string $filterSummary = 'Semua Konten',
        protected string $exportedAt = ''
    ) {}

    public function download(string $filename)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Analisis Konten TikTok');

        $coopName = strtoupper((string) kdkmp_setting('coop_name', 'KDKMP DESA LAWATAN'));
        $coopAddress = (string) kdkmp_setting('coop_address', 'Desa Lawatan, Kab. Tegal');
        $printedAt = $this->exportedAt ?: now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');

        $sheet->mergeCells('A1:P1');
        $sheet->setCellValue('A1', $coopName.' — LAPORAN ANALISIS KONTEN TIKTOK');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF134E5E');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:P2');
        $sheet->setCellValue('A2', $coopAddress.' | Filter: '.$this->filterSummary.' | Dicetak: '.$printedAt);
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setARGB('FF475569');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'No',
            'ID Video',
            'Judul / Caption',
            'Akun TikTok',
            'Tag Kategori',
            'Tgl Upload (WIB)',
            'Durasi',
            'Views',
            'Likes',
            'Komentar',
            'Share',
            'Simpan (Saves)',
            'Downloads',
            'Skor ER (%)',
            'Kategori Performa',
            'URL Video',
        ];

        $headerRow = 4;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:P{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        $row = 5;
        foreach ($this->contents as $idx => $item) {
            $tagsLabel = ! empty($item->tags) ? implode(', ', $item->tags) : '-';
            $authorLabel = $item->author_unique_id ? '@'.ltrim($item->author_unique_id, '@') : ($item->author_nickname ?: '-');
            $uploadWib = $item->published_at ? $item->published_at->copy()->timezone($tz)->format('d/m/Y H:i') : '-';

            $sheet->fromArray([
                $idx + 1,
                $item->video_id,
                $item->title ?: '-',
                $authorLabel,
                $tagsLabel,
                $uploadWib,
                $item->duration_formatted,
                (int) $item->play_count,
                (int) $item->digg_count,
                (int) $item->comment_count,
                (int) $item->share_count,
                (int) $item->collect_count,
                (int) $item->download_count,
                number_format($item->engagement_rate, 2, ',', '.').'%',
                $item->engagement_category['label'],
                $item->tiktok_url,
            ], null, "A{$row}");

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$row}:M{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("H{$row}:N{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("O{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->getStyle("A{$headerRow}:P{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $widths = [
            'A' => 6, 'B' => 20, 'C' => 38, 'D' => 18, 'E' => 24, 'F' => 18, 'G' => 10,
            'H' => 13, 'I' => 12, 'J' => 12, 'K' => 12, 'L' => 14, 'M' => 12, 'N' => 14, 'O' => 18, 'P' => 34,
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
