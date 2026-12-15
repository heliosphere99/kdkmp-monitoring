@extends('layouts.print-a4')
@section('title', 'Rekap Buku Tamu & Kunjungan Operasional')
@section('back_url', route('home', request()->except(['page'])))
@section('doc_heading', 'Cetak Rekap Buku Tamu & Kunjungan (A4)')

@section('a4_content')
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        .gb-print-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.8px;
            line-height: 1.35;
        }
        .gb-print-table th,
        .gb-print-table td {
            border: 1px solid #94a3b8;
            padding: 4px 6px;
            vertical-align: top;
        }
        .gb-print-table th {
            background: #f1f5f9;
            color: #0f4c5c;
            font-weight: 800;
            text-align: left;
        }
    </style>

    @include('components.kop-surat-print')

    <div style="text-align: center; margin: 10px 0 12px;">
        <h2 style="font-size: 13pt; font-weight: 800; margin: 0; color: #0F4C5C;">
            REKAP BUKU TAMU &amp; KUNJUNGAN OPERASIONAL
        </h2>
        <p style="font-size: 8.5pt; color: #475569; margin-top: 3px;">
            Dicetak: {{ $printedAt }}
            @if($visitDate) &bull; Tanggal: {{ $visitDate }} @endif
            @if($q) &bull; Kata kunci: "{{ $q }}" @endif
            &bull; Total: {{ $guestBooks->count() }} kunjungan
        </p>
    </div>

    <table class="gb-print-table">
        <thead>
            <tr>
                <th style="width: 26px; text-align: center;">No</th>
                <th style="width: 78px;">Waktu (WIB)</th>
                <th style="width: 125px;">Nama &amp; Jabatan</th>
                <th style="width: 115px;">Instansi / Asal</th>
                <th>Maksud &amp; Tujuan Kunjungan</th>
                <th style="width: 90px;">Penerima</th>
                <th style="width: 36px; text-align: center;">Foto</th>
            </tr>
        </thead>
        <tbody>
            @forelse($guestBooks as $idx => $gb)
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        {{ $gb->visit_date?->format('d/m/Y') }}<br>
                        <small>{{ substr((string) $gb->visit_time, 0, 5) }} WIB</small>
                    </td>
                    <td>
                        <strong>{{ $gb->guest_name }}</strong>
                        @if($gb->position)
                            <br><small style="color: #64748b;">{{ $gb->position }}</small>
                        @endif
                        @if($gb->phone)
                            <br><small style="color: #64748b;">{{ $gb->phone }}</small>
                        @endif
                    </td>
                    <td>{{ $gb->institution ?: '-' }}</td>
                    <td>
                        {{ $gb->purpose }}
                        @if($gb->notes)
                            <br><small style="color: #475569;"><em>Catatan: {{ $gb->notes }}</em></small>
                        @endif
                    </td>
                    <td>{{ $gb->host_received_by ?: '-' }}</td>
                    <td style="text-align: center;">{{ count((array) ($gb->photos ?? [])) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 18px; color: #64748b;">Tidak ada data kunjungan tamu.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Pengawas / Ketua Koperasi</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $identitas['nama_ketua'] ?? (kdkmp_setting('nama_ketua') ?: '( .................................. )') }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Manajer / Petugas Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
