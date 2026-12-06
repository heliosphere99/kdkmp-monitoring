<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LetterAgendaExport
{
    public function __construct(
        protected Collection $letters,
        protected string $type = 'masuk',
        protected string $filterSummary = 'Semua Periode',
        protected string $exportedAt = ''
    ) {}

    public function download(string $filename)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $isMasuk = $this->type !== 'keluar';
        $sheet->setTitle($isMasuk ? 'Buku Agenda Surat Masuk' : 'Buku Agenda Surat Keluar');

        $coopName = strtoupper((string) kdkmp_setting('coop_name', 'KDKMP DESA LAWATAN'));
        $coopAddress = (string) kdkmp_setting('coop_address', 'Desa Lawatan, Kab. Tegal');
        $printedAt = $this->exportedAt ?: now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $lastCol = $isMasuk ? 'K' : 'J';

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->setCellValue('A1', $coopName.' — BUKU AGENDA '.($isMasuk ? 'SURAT MASUK' : 'SURAT KELUAR'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF134E5E');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->setCellValue('A2', $coopAddress.' | Filter: '.$this->filterSummary.' | Dicetak: '.$printedAt);
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setARGB('FF475569');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = $isMasuk
            ? [
                'No', 'No. Agenda', 'No. Surat Asli', 'Tgl Surat', 'Tgl Diterima',
                'Instansi Pengirim', 'Perihal', 'Kategori', 'Status Tindak Lanjut',
                'Catatan Disposisi', 'Lampiran PDF (Telegram)',
            ]
            : [
                'No', 'No. Agenda', 'No. Surat Asli', 'Tgl Surat', 'Tgl Dikirim',
                'Instansi Tujuan', 'Perihal', 'Kategori',
                'Keterangan', 'Lampiran PDF (Telegram)',
            ];

        $headerRow = 4;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF134E5E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        $row = 5;
        foreach ($this->letters as $idx => $letter) {
            $attachments = collect($letter->attachments ?? [])->pluck('file_name')->filter()->implode(', ');
            $rowData = $isMasuk
                ? [
                    $idx + 1,
                    $letter->agenda_number,
                    $letter->letter_number,
                    $letter->letter_date?->format('d/m/Y') ?? '-',
                    $letter->received_or_sent_date?->format('d/m/Y') ?? '-',
                    $letter->sender_or_recipient,
                    $letter->subject,
                    $letter->category,
                    $letter->follow_up_status ?: '-',
                    $letter->disposition_notes ?: '-',
                    $attachments !== '' ? $attachments : '-',
                ]
                : [
                    $idx + 1,
                    $letter->agenda_number,
                    $letter->letter_number,
                    $letter->letter_date?->format('d/m/Y') ?? '-',
                    $letter->received_or_sent_date?->format('d/m/Y') ?? '-',
                    $letter->sender_or_recipient,
                    $letter->subject,
                    $letter->category,
                    $letter->disposition_notes ?: '-',
                    $attachments !== '' ? $attachments : '-',
                ];

            $sheet->fromArray($rowData, null, "A{$row}");
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $widths = $isMasuk
            ? ['A' => 6, 'B' => 18, 'C' => 24, 'D' => 13, 'E' => 13, 'F' => 26, 'G' => 34, 'H' => 18, 'I' => 22, 'J' => 28, 'K' => 28]
            : ['A' => 6, 'B' => 18, 'C' => 24, 'D' => 13, 'E' => 13, 'F' => 26, 'G' => 34, 'H' => 18, 'I' => 28, 'J' => 28];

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
