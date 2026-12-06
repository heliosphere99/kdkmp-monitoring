@extends('layouts.print-a4')
@section('title', 'Rekap Kehadiran Karyawan A4')
@section('doc_heading', 'Preview & Cetak Rekap Kehadiran Karyawan')
@section('back_url', route('laporan.index', ['tab' => 'sdm', 'start_date' => $startDate, 'end_date' => $endDate]))

@section('toolbar_extra')
    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 cursor-pointer">
        <input type="checkbox" x-model="showPhotos" class="w-3.5 h-3.5 rounded text-[#134E5E]">
        <span>Tampilkan Pas Foto</span>
    </label>
@endsection

@section('a4_content')
    @include('components.kop-surat-print')

    @php
        $recapList = $attendanceRecap ?? collect();
        $totalHadirAll = $recapList->sum('jumlah_hadir');
        $totalIncompleteAll = $recapList->sum('cek_in_only');
    @endphp

    <div class="text-center mb-4">
        <h1 class="text-sm font-extrabold uppercase tracking-wide text-[#134E5E]">LAPORAN REKAP KEHADIRAN KARYAWAN</h1>
        <p class="text-[11px] text-slate-600 mt-0.5">
            Periode: <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong>
            &bull; Dihitung hadir jika <strong>Cek In &amp; Cek Out</strong>
        </p>
    </div>

    <div class="grid grid-cols-3 gap-2.5 mb-4 text-[11px]">
        <div class="rounded-xl border border-slate-300 bg-slate-50 p-2.5">
            <div class="text-slate-500">Total Karyawan</div>
            <div class="text-sm font-extrabold text-slate-800">{{ $recapList->count() }} Orang</div>
        </div>
        <div class="rounded-xl border border-emerald-300 bg-emerald-50/50 p-2.5">
            <div class="text-emerald-800">Total Kehadiran Lengkap</div>
            <div class="text-sm font-extrabold text-emerald-700">{{ $totalHadirAll }} Hari</div>
        </div>
        <div class="rounded-xl border border-amber-300 bg-amber-50/50 p-2.5">
            <div class="text-amber-800">Total Belum Cek Out</div>
            <div class="text-sm font-extrabold text-amber-700">{{ $totalIncompleteAll }} Hari</div>
        </div>
    </div>

    <table class="w-full border-collapse text-[11px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-[#134E5E] px-2.5 py-2 text-center w-9">No</th>
                <th x-show="showPhotos" class="border border-[#134E5E] px-2 py-2 text-center w-12">Foto</th>
                <th class="border border-[#134E5E] px-3 py-2 text-left">No. Pegawai &amp; Nama</th>
                <th class="border border-[#134E5E] px-3 py-2 text-left">Jabatan</th>
                <th class="border border-[#134E5E] px-3 py-2 text-center">Jumlah Hadir</th>
                <th class="border border-[#134E5E] px-3 py-2 text-center">Belum Cek Out</th>
                <th class="border border-[#134E5E] px-2.5 py-2 text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recapList as $idx => $rec)
                <tr class="even:bg-slate-50/50">
                    <td class="border border-slate-300 px-2.5 py-2 text-center font-semibold text-slate-600">{{ $idx + 1 }}</td>
                    <td x-show="showPhotos" class="border border-slate-300 px-2 py-1.5 text-center">
                        @if(!empty($rec['pas_foto_url']))
                            <img src="{{ $rec['pas_foto_url'] }}" alt="{{ $rec['nama_lengkap'] }}" class="w-8 h-8 mx-auto rounded-full object-cover border border-slate-300">
                        @else
                            <span class="text-slate-400">-</span>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-3 py-2">
                        <div class="font-bold text-slate-800">{{ $rec['nama_lengkap'] }}</div>
                        <div class="text-[9.5px] font-mono text-slate-500">{{ $rec['no_pegawai'] }}</div>
                    </td>
                    <td class="border border-slate-300 px-3 py-2 font-semibold text-slate-700">{{ $rec['jabatan'] }}</td>
                    <td class="border border-slate-300 px-3 py-2 text-center font-extrabold text-emerald-700">{{ $rec['jumlah_hadir'] }} Hari</td>
                    <td class="border border-slate-300 px-3 py-2 text-center font-semibold text-amber-700">{{ $rec['cek_in_only'] }} Hari</td>
                    <td class="border border-slate-300 px-2.5 py-2 text-center">{{ $rec['is_active'] ? 'Aktif' : 'Non-Aktif' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="border border-slate-300 py-8 text-center text-slate-400">Belum ada data karyawan.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-8 flex justify-end text-[11px]">
        <div class="w-56 text-center">
            <div>{{ $settings['gerai_kelurahan_nama'] ?? 'Lawatan' }}, {{ format_tanggal_id(now()) }}</div>
            <div class="font-bold text-[#134E5E] mt-0.5">Manajer {{ $identitas['gerai_name'] ?? 'KDKMP' }}</div>
            <div class="h-14"></div>
            <div class="font-bold underline">{{ auth()->user()->name ?? 'Manajer Gerai' }}</div>
        </div>
    </div>
@endsection
