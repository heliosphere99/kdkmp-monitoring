@extends('layouts.print-a4')

@php $isMasuk = ($tab ?? 'masuk') !== 'keluar'; @endphp
@section('title', 'Buku Agenda '.($isMasuk ? 'Surat Masuk' : 'Surat Keluar'))
@section('back_url', route('surat.index', request()->except(['page', 'per_page'])))
@section('doc_heading', 'Cetak Buku Agenda '.($isMasuk ? 'Surat Masuk' : 'Surat Keluar').' (A4)')

@section('a4_content')
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        .agenda-print-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 8.8px;
            line-height: 1.3;
        }
        .agenda-print-table th,
        .agenda-print-table td {
            border: 1px solid #94a3b8;
            padding: 4px 5px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .agenda-print-table th {
            background-color: #134E5E !important;
            color: #ffffff !important;
            font-weight: 700;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .agenda-stripe {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    </style>

    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-3">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            BUKU AGENDA {{ $isMasuk ? 'SURAT MASUK' : 'SURAT KELUAR' }}
        </div>
        <div class="text-[10px] text-slate-600 mt-1">
            @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                <strong>Periode Surat:</strong> {{ $filters['start_date'] ?: '...' }} s/d {{ $filters['end_date'] ?: '...' }} &nbsp;|&nbsp;
            @endif
            @if(!empty($filters['category']))
                <strong>Kategori:</strong> {{ $filters['category'] }} &nbsp;|&nbsp;
            @endif
            @if($isMasuk && !empty($filters['follow_up_status']))
                <strong>Status:</strong> {{ $filters['follow_up_status'] }} &nbsp;|&nbsp;
            @endif
            <strong>Dicetak:</strong> {{ $printedAt }} &nbsp;&bull;&nbsp; Total: <strong>{{ $letters->count() }} surat</strong>
        </div>
    </div>

    <table class="agenda-print-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">No</th>
                <th style="width: 12%;">No. Agenda</th>
                <th style="width: 14%;">No. Surat Asli</th>
                <th style="width: 9%; text-align: center;">Tgl Surat</th>
                <th style="width: 9%; text-align: center;">{{ $isMasuk ? 'Tgl Diterima' : 'Tgl Dikirim' }}</th>
                <th style="width: 16%;">{{ $isMasuk ? 'Instansi Pengirim' : 'Instansi Tujuan' }}</th>
                <th style="width: 18%;">Perihal</th>
                <th style="width: 9%;">Kategori</th>
                <th style="width: 9%;">{{ $isMasuk ? 'Tindak Lanjut / Ket.' : 'Keterangan' }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($letters as $idx => $letter)
                <tr class="{{ $idx % 2 === 1 ? 'agenda-stripe' : '' }}">
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td class="font-mono font-bold text-[#134E5E]">{{ $letter->agenda_number }}</td>
                    <td class="font-bold text-slate-800">{{ $letter->letter_number }}</td>
                    <td style="text-align: center;">{{ $letter->letter_date?->format('d/m/Y') ?? '-' }}</td>
                    <td style="text-align: center;">{{ $letter->received_or_sent_date?->format('d/m/Y') ?? '-' }}</td>
                    <td class="font-semibold">{{ $letter->sender_or_recipient }}</td>
                    <td>{{ $letter->subject }}</td>
                    <td>{{ $letter->category }}</td>
                    <td>
                        @if($isMasuk && $letter->follow_up_status)
                            <div class="font-bold">{{ $letter->follow_up_status }}</div>
                        @endif
                        @if($letter->disposition_notes)
                            <div class="text-[8px] text-slate-600">{{ $letter->disposition_notes }}</div>
                        @elseif(!$isMasuk)
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align: center; padding: 16px; color: #64748b;">
                        Tidak ada arsip surat pada filter ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-6 grid grid-cols-2 gap-8 text-[10.5px] text-center" style="break-inside: avoid; page-break-inside: avoid;">
        <div>
            <div class="text-slate-600">Petugas Pencetak / Administrasi,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? '( ........................................ )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Mengetahui, Manajer Gerai</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $managerName ?: '( ........................................ )' }}</div>
        </div>
    </div>

    <script>
        window.addEventListener('load', function () {
            var imgs = Array.from(document.querySelectorAll('img')).map(function (img) {
                if (img.complete) return Promise.resolve();
                return new Promise(function (resolve) {
                    img.addEventListener('load', resolve, { once: true });
                    img.addEventListener('error', resolve, { once: true });
                });
            });
            var fontsReady = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();
            Promise.all([Promise.all(imgs), fontsReady]).then(function () {
                setTimeout(function () {
                    window.print();
                }, 250);
            });
        });
    </script>
@endsection
