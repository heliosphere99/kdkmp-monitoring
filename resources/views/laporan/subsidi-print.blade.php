@extends('layouts.print-a4')
@section('title', 'Laporan Sebaran Barang Subsidi')
@section('back_url', route('laporan.index', ['tab' => 'subsidi', 'start_date' => $startDate, 'end_date' => $endDate]))
@section('doc_heading', 'Laporan Sebaran Barang Subsidi')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">LAPORAN SEBARAN &amp; VERIFIKASI PENERIMA BARANG SUBSIDI</div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Periode: <span class="font-semibold">{{ format_tanggal_id($startDate) }}</span> s/d <span class="font-semibold">{{ format_tanggal_id($endDate) }}</span>
            &bull; Dicetak: {{ $printedAt ?? '-' }}
        </div>
    </div>

    <!-- Ringkasan & Sebaran Wilayah -->
    <div class="grid grid-cols-4 gap-2 mb-4 text-[10px]">
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Total Penerima</div>
            <div class="text-sm font-black text-[#134E5E]">{{ number_format($subsidiSummary['total_konsumen'] ?? 0) }} Konsumen</div>
            <div class="text-emerald-700 font-semibold">Warga Desa: {{ number_format($subsidiSummary['warga_desa_konsumen'] ?? 0) }}</div>
        </div>
        <div class="border border-emerald-300 rounded p-2.5 bg-emerald-50/60">
            <div class="text-emerald-800">Porsi Warga Desa</div>
            <div class="text-sm font-black text-[#16A34A]">{{ number_format($subsidiSummary['warga_desa_pct'] ?? 0, 1, ',', '.') }}%</div>
            <div class="text-slate-500">Dari total volume subsidi</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Total Volume / Nota</div>
            <div class="text-sm font-black text-slate-800">{{ $subsidiSummary['total_qty_fmt'] ?? '0' }} unit</div>
            <div class="text-slate-500">{{ number_format($subsidiSummary['total_transaksi'] ?? 0) }}x transaksi</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Total Nilai Penyaluran</div>
            <div class="text-sm font-black text-slate-900">{{ $subsidiSummary['total_nilai_rp'] ?? rupiah(0) }}</div>
            <div class="text-slate-500">Produk subsidi &amp; pupuk</div>
        </div>
    </div>

    <!-- Ringkasan Grafik Sebaran per Barang Subsidi -->
    @if(!empty($subsidiProductChart) && count($subsidiProductChart) > 0)
        <div class="mb-4 border border-slate-300 rounded p-3">
            <div class="text-[11px] font-extrabold text-[#134E5E] mb-2">Rekapitulasi Volume per Barang Subsidi</div>
            <div class="space-y-1.5 text-[10px]">
                @foreach($subsidiProductChart as $pc)
                    <div>
                        <div class="flex justify-between mb-0.5">
                            <span class="font-bold text-slate-800">{{ $pc['nama'] }} ({{ $pc['sku'] }})</span>
                            <span class="font-semibold text-slate-700">{{ $pc['qty_fmt'] }} {{ $pc['satuan'] }} &bull; {{ $pc['nilai_rp'] }} &bull; Warga Desa: {{ number_format((float) $pc['warga_desa_pct'], 1, ',', '.') }}%</span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-[#134E5E]" style="width: {{ min(100, (float) $pc['pct']) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Rekapitulasi per RT / RW -->
    @if(!empty($subsidiRtRwRecap) && count($subsidiRtRwRecap) > 0)
        <div class="mb-4">
            <div class="text-[11px] font-extrabold text-[#134E5E] mb-1.5">Rekapitulasi Sebaran Barang Subsidi per RT / RW</div>
            <table class="w-full border-collapse text-[10px]">
                <thead>
                    <tr class="bg-[#134E5E] text-white">
                        <th class="border border-slate-300 px-2 py-1 text-left">RT / RW</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Wilayah</th>
                        <th class="border border-slate-300 px-2 py-1 text-center">Penerima</th>
                        <th class="border border-slate-300 px-2 py-1 text-center">Transaksi</th>
                        <th class="border border-slate-300 px-2 py-1 text-center">Total Qty</th>
                        <th class="border border-slate-300 px-2 py-1 text-right">Total Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($subsidiRtRwRecap as $rec)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1 font-mono font-bold">{{ $rec['label'] }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ $rec['wilayah'] }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['konsumen_count'] }} org</td>
                            <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['transaksi'] }}x</td>
                            <td class="border border-slate-300 px-2 py-1 text-center">{{ $rec['qty_fmt'] }} unit</td>
                            <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ $rec['nilai_rp'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- Tabel Konsumen Penerima -->
    @php $allRows = $subsidiRows ?? $subsidiPaginated ?? collect(); @endphp
    <table class="w-full border-collapse text-[10px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Konsumen</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center w-24">Wilayah</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Barang Subsidi Diterima</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center w-16">Transaksi</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Total Nilai</th>
            </tr>
        </thead>
        <tbody>
            @forelse($allRows as $i => $r)
                <tr class="{{ $i % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $i + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                        <div class="font-bold text-slate-900">{{ $r['nama'] }}</div>
                        <div class="text-[9px] text-slate-500">
                            {{ $r['is_anggota'] ? 'Anggota' : 'Non-Anggota' }}
                            @if($r['is_petani']) &bull; Petani e-RDKK @endif
                            @if(!empty($r['poktan']) && $r['poktan'] !== '-') &bull; {{ $r['poktan'] }} @endif
                        </div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center font-semibold">
                        <div>{{ $r['wilayah'] }}</div>
                        @if(!empty($r['rt_rw']) && $r['rt_rw'] !== '-')
                            <div class="font-mono text-[9px] font-bold text-sky-900">{{ $r['rt_rw'] }}</div>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ $r['items_summary'] }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center font-bold">{{ $r['jumlah_transaksi'] }}x</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-bold">{{ $r['total_belanja_rp'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="border border-slate-300 px-3 py-6 text-center text-slate-400">Tidak ada data sebaran barang subsidi pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Pengawas / Ketua Koperasi</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $identitas['nama_ketua'] ?? '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Dibuat Oleh, Manajer / Admin Gerai</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
