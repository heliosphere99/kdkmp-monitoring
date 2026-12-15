@extends('layouts.print-a4')
@section('title', 'Rekap Data Warga & Konsumen per RT/RW')
@section('back_url', route('master.index', array_merge(['tab' => 'konsumen'], array_filter(request()->only(['q', 'asal_wilayah', 'status_khusus', 'rt', 'rw'])))))
@section('doc_heading', 'Cetak Rekap Data Warga & Konsumen per RT/RW (A4)')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            REKAP DATA WARGA, ANGGOTA &amp; PETANI PER RT / RW
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Dicetak: {{ $printedAt }}
            @if($wilayah) &bull; Wilayah: {{ $wilayah }} @endif
            @if($rwFilter) &bull; RW {{ $rwFilter }} @endif
            @if($rtFilter) &bull; RT {{ $rtFilter }} @endif
            @if($status) &bull; Status: {{ strtoupper($status) }} @endif
            @if($q) &bull; Kata kunci: "{{ $q }}" @endif
            &bull; Total: <strong>{{ number_format($customers->count()) }}</strong> warga
        </div>
    </div>

    {{-- 1. Tabel Rekapitulasi Pengelompokan per RT / RW --}}
    <div class="mb-5">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            1. Ringkasan Sebaran Warga per RT / RW (Standar 3 Digit Dukcapil)
        </div>
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">RT / RW</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center">Warga Desa</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center">Luar Desa</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center">Anggota Koperasi</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center">Petani e-RDKK</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center font-bold">Total Warga</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rtRwRecap as $idx => $rec)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono font-bold text-slate-900">{{ $rec['label'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['warga_desa'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['luar_desa'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['anggota'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['petani'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center font-extrabold text-[#134E5E]">{{ $rec['total'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="border border-slate-300 px-2 py-3 text-center text-slate-400">Belum ada data warga.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- 2. Daftar Lengkap Data Warga Terkelompok --}}
    <div>
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            2. Daftar Rinci Warga ({{ number_format($customers->count()) }} Orang)
        </div>
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-24">RT / RW</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Lengkap</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-20">Wilayah</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Alamat / Dusun</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">NIK (Tersamar)</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $idx => $c)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono font-bold text-slate-800">{{ $c->rt_rw_label }}</td>
                        <td class="border border-slate-300 px-2 py-1">
                            <div class="font-bold text-slate-900">{{ $c->nama_lengkap }}</div>
                            @if($c->no_whatsapp)
                                <div class="text-[9px] text-slate-500">WA: {{ $c->no_whatsapp }}</div>
                            @endif
                        </td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $c->asal_wilayah }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $c->alamat_singkat ?: '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono text-[9px]">{{ $c->nik_masked ?: '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-[9px]">
                            @php
                                $st = [];
                                if ($c->is_anggota_koperasi) $st[] = 'Anggota';
                                if ($c->is_petani_erdkk) $st[] = 'Petani';
                                if (empty($st)) $st[] = 'Umum';
                            @endphp
                            {{ implode(', ', $st) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="border border-slate-300 px-2 py-4 text-center text-slate-400">Tidak ada data warga sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Pengawas / Ketua Koperasi</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ ($identitas['nama_ketua'] ?? '') ?: '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Manajer / Petugas Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
