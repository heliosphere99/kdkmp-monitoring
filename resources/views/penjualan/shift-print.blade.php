@extends('layouts.print-a4')
@section('title', 'Sales Per Day (' . ($mode === 'konsumen' ? 'Per Konsumen' : 'Per Barang') . ') — ' . $shift->shift_nama)
@section('doc_heading', 'Sales Per Day (' . ($mode === 'konsumen' ? 'Berdasarkan Konsumen' : 'Berdasarkan Barang') . ') — ' . $shift->shift_nama)
@section('back_url', route('penjualan.index', ['tab' => 'tutup-shift']))

@section('toolbar_extra')
    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5 text-xs font-bold">
        <a href="{{ route('penjualan.shift.print', ['shift' => $shift, 'mode' => 'barang']) }}"
           class="px-3 py-1.5 rounded-lg transition {{ $mode === 'barang' ? 'bg-white text-[#134E5E] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
            📦 Berdasarkan Barang
        </a>
        <a href="{{ route('penjualan.shift.print', ['shift' => $shift, 'mode' => 'konsumen']) }}"
           class="px-3 py-1.5 rounded-lg transition {{ $mode === 'konsumen' ? 'bg-white text-[#134E5E] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
            👥 Berdasarkan Konsumen
        </a>
    </div>
@endsection

@section('a4_content')
    @include('components.kop-surat-print')

    <div class="text-center mb-4">
        <h1 class="text-sm font-extrabold uppercase tracking-wide text-[#134E5E]">
            {{ $mode === 'konsumen'
                ? 'LAPORAN SALES PER DAY — BERDASARKAN KONSUMEN'
                : 'LAPORAN SALES PER DAY — DAFTAR BARANG KELUAR / TERJUAL' }}
        </h1>
        <p class="text-[11px] text-slate-600 mt-0.5">
            {{ $shift->shift_nama }} &bull; Tanggal Operasional: <strong>{{ format_tanggal_id($shift->tanggal) }}</strong>
        </p>
    </div>

    <!-- Ringkasan Shift & Rekonsiliasi -->
    <div class="rounded-xl border border-slate-300 bg-slate-50/70 p-3 mb-4 grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-[10.5px]">
        <div>
            <div class="text-slate-500">Kasir Tutup Shift</div>
            <div class="font-bold text-slate-800">{{ $shift->user?->name ?? '-' }}</div>
            <div class="text-[9.5px] text-slate-400">Tutup: {{ format_tanggal_id($shift->closed_at, true) }}</div>
        </div>
        <div>
            <div class="text-slate-500">Total Omzet Sistem</div>
            <div class="font-extrabold text-[#134E5E] text-xs">{{ rupiah($shift->total_penjualan_sistem) }}</div>
            <div class="text-[9.5px] text-slate-500">{{ $shift->sales->count() }} Nota Transaksi</div>
        </div>
        <div>
            <div class="text-slate-500">Tunai / Non-Tunai</div>
            <div class="font-bold text-emerald-700">{{ rupiah($shift->total_tunai_sistem) }}</div>
            <div class="text-[9.5px] text-sky-700 font-semibold">Non-Tunai: {{ rupiah($shift->total_non_tunai_sistem) }}</div>
        </div>
        <div>
            <div class="text-slate-500">Agrinas / UMKM</div>
            <div class="font-bold text-amber-700">{{ rupiah($shift->total_agrinas) }}</div>
            <div class="text-[9.5px] text-slate-600">UMKM: {{ rupiah($shift->total_umkm) }}</div>
        </div>
    </div>

    @if($mode === 'barang')
        <p class="text-[10px] text-slate-600 mb-2 italic">
            * Digunakan untuk mencocokkan (tracking) jumlah barang keluar / terjual di gerai dengan catatan stok sistem.
        </p>
        <table class="w-full border-collapse text-[10.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-[#134E5E] px-2 py-2 text-center w-8">No</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-left">SKU / Barang</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Sumber</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Nota</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-right">Qty Keluar</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Satuan</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-right">Total Nilai</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Stok Jual Sistem</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center w-16">Cek Fisik</th>
                </tr>
            </thead>
            <tbody>
                @forelse($itemsBreakdown as $idx => $item)
                    <tr class="even:bg-slate-50/50">
                        <td class="border border-slate-300 px-2 py-1.5 text-center text-slate-600">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2.5 py-1.5">
                            <div class="font-bold text-slate-800">{{ $item['nama'] }}</div>
                            <div class="text-[9px] font-mono text-slate-500">{{ $item['sku'] }}{{ $item['barcode'] ? ' • ' . $item['barcode'] : '' }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center text-[9.5px] font-bold">{{ $item['sumber'] }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $item['nota_count'] }}x</td>
                        <td class="border border-slate-300 px-2.5 py-1.5 text-right font-extrabold text-[#134E5E]">{{ $item['qty_fmt'] }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $item['satuan'] }}</td>
                        <td class="border border-slate-300 px-2.5 py-1.5 text-right font-bold">{{ $item['total_nilai_rp'] }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center font-semibold text-slate-700">{{ $item['stok_jual_sekarang'] }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center text-slate-400">☐ Cocok</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="border border-slate-300 py-8 text-center text-slate-400">Tidak ada barang terjual pada shift ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if(!empty($itemsBreakdown))
                <tfoot>
                    <tr class="bg-slate-100 font-extrabold">
                        <td colspan="4" class="border border-slate-300 px-2.5 py-2 text-right">TOTAL BARANG KELUAR ({{ count($itemsBreakdown) }} Jenis)</td>
                        <td class="border border-slate-300 px-2.5 py-2 text-right text-[#134E5E]">{{ rtrim(rtrim(number_format(collect($itemsBreakdown)->sum('qty'), 2, ',', '.'), '0'), ',') }}</td>
                        <td class="border border-slate-300 px-2 py-2"></td>
                        <td class="border border-slate-300 px-2.5 py-2 text-right text-[#134E5E]">{{ rupiah(collect($itemsBreakdown)->sum('total_nilai')) }}</td>
                        <td colspan="2" class="border border-slate-300 px-2 py-2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @else
        <table class="w-full border-collapse text-[10.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-[#134E5E] px-2 py-2 text-center w-8">No</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-left">Konsumen</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Jml Nota</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-left">No. Nota &amp; Metode</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-left">Rincian Barang Dibeli</th>
                    <th class="border border-[#134E5E] px-2 py-2 text-center">Total Qty</th>
                    <th class="border border-[#134E5E] px-2.5 py-2 text-right">Total Belanja</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customersBreakdown as $idx => $cust)
                    <tr class="even:bg-slate-50/50">
                        <td class="border border-slate-300 px-2 py-1.5 text-center text-slate-600">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2.5 py-1.5">
                            <div class="font-bold text-slate-800">{{ $cust['nama'] }}</div>
                            <div class="text-[9px] text-slate-500">
                                {{ $cust['wilayah'] }}{{ $cust['is_anggota'] ? ' • Anggota' : '' }}{{ $cust['is_petani'] ? ' • Petani' : '' }}
                            </div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center font-bold">{{ $cust['transaksi_count'] }}x</td>
                        <td class="border border-slate-300 px-2.5 py-1.5">
                            <div class="font-mono text-[9.5px] font-semibold text-[#134E5E]">{{ $cust['no_notas'] }}</div>
                            <div class="text-[9px] text-slate-500">{{ $cust['metodes'] }}</div>
                        </td>
                        <td class="border border-slate-300 px-2.5 py-1.5 text-[9.5px] text-slate-700">{{ $cust['items_summary'] }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center font-bold">{{ $cust['total_qty_fmt'] }}</td>
                        <td class="border border-slate-300 px-2.5 py-1.5 text-right font-extrabold text-[#134E5E]">{{ $cust['total_belanja_rp'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="border border-slate-300 py-8 text-center text-slate-400">Tidak ada transaksi konsumen pada shift ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if(!empty($customersBreakdown))
                <tfoot>
                    <tr class="bg-slate-100 font-extrabold">
                        <td colspan="5" class="border border-slate-300 px-2.5 py-2 text-right">TOTAL KESELURUHAN ({{ count($customersBreakdown) }} Konsumen)</td>
                        <td class="border border-slate-300 px-2 py-2 text-center">{{ rtrim(rtrim(number_format(collect($customersBreakdown)->sum('total_qty'), 2, ',', '.'), '0'), ',') }}</td>
                        <td class="border border-slate-300 px-2.5 py-2 text-right text-[#134E5E]">{{ rupiah(collect($customersBreakdown)->sum('total_belanja')) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    <div class="mt-8 grid grid-cols-2 gap-8 text-[10.5px]">
        <div class="text-center">
            <div>Dibuat / Kasir Shift,</div>
            <div class="h-14"></div>
            <div class="font-bold underline">{{ $shift->user?->name ?? 'Kasir Gerai' }}</div>
        </div>
        <div class="text-center">
            <div>{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="font-bold text-[#134E5E] mt-0.5">Diperiksa Manajer,</div>
            <div class="h-14"></div>
            <div class="font-bold underline">{{ auth()->user()->name ?? 'Manajer Gerai' }}</div>
        </div>
    </div>
    <div class="mt-4 text-[9px] text-slate-400 text-right">Dicetak pada: {{ $printedAt }}</div>
@endsection
