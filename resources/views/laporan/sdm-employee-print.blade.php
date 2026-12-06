@extends('layouts.print-a4')
@section('title', 'Laporan Kehadiran — ' . $employee->nama_lengkap)
@section('doc_heading', 'Preview & Cetak Laporan Kehadiran: ' . $employee->nama_lengkap)
@section('back_url', route('laporan.index', ['tab' => 'sdm', 'start_date' => $startDate, 'end_date' => $endDate]))

@section('toolbar_extra')
    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 cursor-pointer">
        <input type="checkbox" x-model="showPhotos" class="w-3.5 h-3.5 rounded text-[#134E5E]">
        <span>Tampilkan Foto Selfie</span>
    </label>
@endsection

@section('a4_content')
    @include('components.kop-surat-print')

    <div class="text-center mb-4">
        <h1 class="text-sm font-extrabold uppercase tracking-wide text-[#134E5E]">LAPORAN KEHADIRAN KARYAWAN</h1>
        <p class="text-[11px] text-slate-600 mt-0.5">
            Periode: <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong>
        </p>
    </div>

    <!-- Biodata & Ringkasan Karyawan -->
    <div class="rounded-xl border border-slate-300 bg-slate-50/70 p-3.5 mb-4 flex items-center gap-4 text-[11px]">
        @if(!empty($pasFotoUrl))
            <div class="w-16 h-20 rounded-lg border border-slate-300 bg-white overflow-hidden flex-shrink-0 flex items-center justify-center">
                <img src="{{ $pasFotoUrl }}" alt="{{ $employee->nama_lengkap }}" class="w-full h-full object-cover">
            </div>
        @endif
        <div class="flex-1 grid grid-cols-2 gap-x-4 gap-y-1">
            <div><span class="text-slate-500">Nama Pegawai:</span> <strong class="text-slate-900">{{ $employee->nama_lengkap }}</strong></div>
            <div><span class="text-slate-500">Hadir (Cek In &amp; Cek Out):</span> <strong class="text-emerald-700 text-xs">{{ $jumlahHadir }} Hari</strong></div>
            <div><span class="text-slate-500">No. Pegawai:</span> <strong class="font-mono text-slate-800">{{ $employee->no_pegawai }}</strong></div>
            <div><span class="text-slate-500">Belum Cek Out:</span> <strong class="text-amber-700">{{ $cekInSaja }} Hari</strong></div>
            <div><span class="text-slate-500">Jabatan:</span> <strong class="text-slate-800">{{ $employee->jabatan }}</strong></div>
            <div><span class="text-slate-500">Waktu Cetak:</span> <span class="text-slate-700">{{ $printedAt }}</span></div>
        </div>
    </div>

    <!-- Tabel Rincian Kehadiran Harian -->
    <table class="w-full border-collapse text-[10.5px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-[#134E5E] px-2 py-2 text-center w-8">No</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-left">Hari &amp; Tanggal</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-center">Cek In</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-center">Cek Out</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-left">Ketepatan &amp; Area</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-left">Jadwal &amp; Catatan</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                <tr class="even:bg-slate-50/50">
                    <td class="border border-slate-300 px-2 py-2 text-center font-semibold text-slate-600">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2.5 py-2">
                        <div class="font-bold text-slate-800">{{ $row['hari'] }}</div>
                        <div class="text-slate-600">{{ $row['tanggal'] }}</div>
                    </td>
                    <td class="border border-slate-300 px-2 py-2 text-center">
                        <div class="font-mono font-bold text-slate-800">{{ $row['masuk_jam'] }}</div>
                        <div class="text-[9.5px] text-slate-500">{{ $row['masuk_lokasi'] }}</div>
                        @if(!empty($row['selfie_masuk_url']))
                            <img x-show="showPhotos" src="{{ $row['selfie_masuk_url'] }}" alt="Selfie Cek In"
                                 class="mt-1 mx-auto w-12 h-9 object-cover rounded border border-slate-300">
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2 py-2 text-center">
                        <div class="font-mono font-bold text-slate-800">{{ $row['pulang_jam'] }}</div>
                        <div class="text-[9.5px] text-slate-500">{{ $row['pulang_lokasi'] }}</div>
                        @if(!empty($row['selfie_pulang_url']))
                            <img x-show="showPhotos" src="{{ $row['selfie_pulang_url'] }}" alt="Selfie Cek Out"
                                 class="mt-1 mx-auto w-12 h-9 object-cover rounded border border-slate-300">
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2.5 py-2">
                        <div class="font-semibold text-slate-800">{{ $row['status_ketepatan'] }}</div>
                        <div class="text-[9.5px] text-slate-500">{{ $row['status_area'] }}</div>
                    </td>
                    <td class="border border-slate-300 px-2.5 py-2">
                        <div class="text-[9.5px] text-slate-700">{{ $row['status_jadwal'] }}</div>
                        @if(!empty($row['catatan']))
                            <div class="text-[9px] italic text-slate-500 mt-0.5">{{ $row['catatan'] }}</div>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2 py-2 text-center font-bold {{ $row['is_hadir'] ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ $row['status_label'] }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="border border-slate-300 py-8 text-center text-slate-400">
                        Tidak ada catatan kehadiran pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Tanda Tangan -->
    <div class="mt-8 flex justify-end text-[11px]">
        <div class="w-56 text-center">
            <div>{{ $settings['gerai_kelurahan_nama'] ?? 'Lawatan' }}, {{ format_tanggal_id(now()) }}</div>
            <div class="font-bold text-[#134E5E] mt-0.5">Manajer {{ $identitas['gerai_name'] ?? 'KDKMP' }}</div>
            <div class="h-14"></div>
            <div class="font-bold underline">{{ auth()->user()->name ?? 'Manajer Gerai' }}</div>
        </div>
    </div>
@endsection
