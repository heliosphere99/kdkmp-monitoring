@extends('layouts.print-a4')
@section('title', 'Laporan Penjualan Barang (Terlaris)')
@section('back_url', route('penjualan.index', ['tab' => 'penjualan-barang', 'start_date' => $startDate, 'end_date' => $endDate, 'kategori' => $kategori, 'sumber_barang' => $sumber]))
@section('doc_heading', 'Laporan Penjualan Barang')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">LAPORAN PENJUALAN &amp; PERINGKAT BARANG TERLARIS</div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Periode: <span class="font-semibold">{{ format_tanggal_id($startDate) }}</span> s/d <span class="font-semibold">{{ format_tanggal_id($endDate) }}</span>
            @if(!empty($kategori)) &bull; Jenis: <span class="font-semibold">{{ $kategori }}</span> @endif
            @if(!empty($sumber)) &bull; Sumber: <span class="font-semibold">{{ $sumber }}</span> @endif
            &bull; Dicetak: {{ $printedAt ?? '-' }}
        </div>
    </div>

    <div class="grid grid-cols-4 gap-2 mb-4 text-[10px]">
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Jenis Barang Terjual</div>
            <div class="text-sm font-black text-[#134E5E]">{{ number_format($summary['total_jenis'] ?? 0) }} Produk</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Total Qty Terjual</div>
            <div class="text-sm font-black text-slate-800">{{ $summary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="border border-emerald-300 rounded p-2.5 bg-emerald-50/60">
            <div class="text-emerald-800">Total Omzet Penjualan</div>
            <div class="text-sm font-black text-[#16A34A]">{{ $summary['total_omzet_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Estimasi Laba Kotor</div>
            <div class="text-sm font-black text-slate-900">{{ $summary['total_laba_rp'] ?? rupiah(0) }}</div>
        </div>
    </div>

    <table class="w-full border-collapse text-[10px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-8">Rank</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Barang &amp; SKU</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Jenis Barang</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center w-16">Sumber</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center w-16">Nota</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-20">Qty Terjual</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Total Omzet</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Est. Laba</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1.5 text-center font-bold">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                        <div class="font-bold text-slate-900">{{ $row['nama'] }}</div>
                        <div class="text-[9px] font-mono text-slate-500">{{ $row['sku'] }} @if(!empty($row['is_subsidi'])) &bull; SUBSIDI @endif</div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ $row['kategori'] }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $row['sumber'] }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $row['frekuensi_nota'] }}x</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-extrabold text-[#134E5E]">{{ $row['qty_fmt'] }} {{ $row['satuan'] }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-bold">{{ $row['omzet_rp'] }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-semibold text-emerald-700">{{ $row['laba_rp'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="border border-slate-300 px-3 py-6 text-center text-slate-400">Tidak ada penjualan barang pada periode &amp; filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Manajer Gerai</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $identitas['nama_ketua'] ?? '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Petugas Pencetak,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
