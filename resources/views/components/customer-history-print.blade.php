@extends('layouts.print-a4')
@section('title', ($docTitle ?? 'Riwayat Transaksi Konsumen') . ' - ' . ($customerRow['nama'] ?? 'Konsumen'))
@section('back_url', $backUrl ?? url()->previous())
@section('doc_heading', $docTitle ?? 'Riwayat Transaksi Konsumen')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-5">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">{{ $docTitle ?? 'RIWAYAT PEMBELIAN / PENERIMAAN KONSUMEN' }}</div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Periode: <span class="font-semibold">{{ format_tanggal_id($startDate) }}</span> s/d <span class="font-semibold">{{ format_tanggal_id($endDate) }}</span>
        </div>
    </div>

    <!-- Identitas Konsumen & Ringkasan -->
    <div class="border border-slate-300 rounded-lg p-3.5 mb-5 bg-slate-50/60">
        <table class="w-full text-[11px] text-slate-700">
            <tbody>
                <tr>
                    <td class="py-0.5 w-32 text-slate-500">Nama Konsumen</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-extrabold text-slate-900">{{ $customerRow['nama'] ?? '-' }}</td>
                    <td class="py-0.5 w-32 text-slate-500">Jumlah Transaksi</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-extrabold text-[#134E5E]">{{ $customerRow['jumlah_transaksi'] ?? 0 }}x Nota</td>
                </tr>
                <tr>
                    <td class="py-0.5 text-slate-500">Asal Wilayah</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-semibold">
                        {{ $customerRow['wilayah'] ?? '-' }}
                        @if(!empty($customerRow['rt_rw']) && $customerRow['rt_rw'] !== '-')
                            <span class="ml-1 font-mono text-sky-900 font-bold">({{ $customerRow['rt_rw'] }})</span>
                        @endif
                    </td>
                    <td class="py-0.5 text-slate-500">Total Qty Barang</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-bold">{{ $customerRow['total_qty_fmt'] ?? '0' }} unit</td>
                </tr>
                <tr>
                    <td class="py-0.5 text-slate-500">Status Segmen</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-semibold">
                        @php
                            $badges = [];
                            if (!empty($customerRow['is_anggota'])) $badges[] = 'Anggota Koperasi';
                            if (!empty($customerRow['is_petani'])) $badges[] = 'Petani e-RDKK';
                            if (empty($badges)) $badges[] = !empty($customerRow['customer_id']) ? 'Konsumen Terdaftar' : 'Pembeli Umum';
                        @endphp
                        {{ implode(' • ', $badges) }}
                        @if(!empty($customerRow['poktan']) && $customerRow['poktan'] !== '-')
                            (Poktan: {{ $customerRow['poktan'] }})
                        @endif
                    </td>
                    <td class="py-0.5 text-slate-500">Total Nilai Belanja</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-black text-emerald-700">{{ $customerRow['total_belanja_rp'] ?? rupiah(0) }}</td>
                </tr>
                <tr>
                    <td class="py-0.5 text-slate-500">NIK / No. WA</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-mono text-[10px]">
                        {{ ($customerRow['nik_masked'] ?? '-') !== '-' ? 'NIK: '.$customerRow['nik_masked'] : 'NIK: -' }}
                        @if(!empty($customerRow['no_wa']) && $customerRow['no_wa'] !== '-')
                            • WA: {{ $customerRow['no_wa'] }}
                        @endif
                    </td>
                    <td class="py-0.5 text-slate-500">Dicetak pada</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 text-[10px]">{{ $printedAt ?? '-' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Ringkasan Barang -->
    <div class="mb-4 text-[11px] bg-emerald-50/50 border border-emerald-200 rounded-lg px-3.5 py-2">
        <span class="font-bold text-[#134E5E]">Ringkasan Barang:</span>
        <span class="text-slate-700">{{ $customerRow['items_summary'] ?? '-' }}</span>
    </div>

    <!-- Tabel Riwayat Nota & Item -->
    <table class="w-full border-collapse text-[11px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2.5 py-1.5 text-center w-8">No</th>
                <th class="border border-slate-300 px-2.5 py-1.5 text-left w-36">No. Nota &amp; Tanggal</th>
                <th class="border border-slate-300 px-2.5 py-1.5 text-left">Rincian Item Barang</th>
                <th class="border border-slate-300 px-2.5 py-1.5 text-left w-24">Pembayaran</th>
                <th class="border border-slate-300 px-2.5 py-1.5 text-right w-24">Total Nota</th>
            </tr>
        </thead>
        <tbody>
            @forelse($customerRow['transactions'] ?? [] as $idx => $trx)
                <tr class="align-top {{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2.5 py-2 text-center font-semibold">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2.5 py-2">
                        <div class="font-mono font-bold text-[#134E5E]">{{ $trx['no_nota'] }}</div>
                        <div class="text-[10px] text-slate-600 mt-0.5">{{ $trx['tanggal'] }}</div>
                        @if(!empty($trx['kasir']) && $trx['kasir'] !== '-')
                            <div class="text-[9px] text-slate-400">Kasir: {{ $trx['kasir'] }}</div>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2.5 py-2">
                        <ul class="space-y-0.5">
                            @foreach($trx['items'] ?? [] as $item)
                                <li class="flex justify-between gap-2 text-[10px]">
                                    <span>
                                        <span class="font-semibold text-slate-800">{{ $item['nama'] }}</span>
                                        <span class="text-slate-500">({{ $item['qty_fmt'] }} {{ $item['satuan'] }} &times; {{ $item['harga_rp'] }})</span>
                                    </span>
                                    <span class="font-semibold text-slate-800 whitespace-nowrap">{{ $item['subtotal_rp'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if(!empty($trx['pupuk_info']))
                            <div class="text-[9px] text-emerald-700 font-semibold mt-1">Pupuk e-RDKK: {{ $trx['pupuk_info'] }}</div>
                        @endif
                        @if(!empty($trx['catatan']))
                            <div class="text-[9px] text-slate-500 italic mt-0.5">Catatan: {{ $trx['catatan'] }}</div>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-2.5 py-2 text-[10px]">{{ $trx['metode'] ?? '-' }}</td>
                    <td class="border border-slate-300 px-2.5 py-2 text-right font-extrabold text-slate-900">{{ $trx['total_rp'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="border border-slate-300 px-3 py-6 text-center text-slate-400">Tidak ada riwayat transaksi pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Tanda Tangan -->
    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Konsumen / Penerima,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $customerRow['nama'] ?? '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Petugas / Pengurus Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
