@extends('layouts.print-a4')
@section('title', 'Nota Penjualan - ' . $sale->no_nota)
@section('back_url', route('penjualan.index'))
@section('doc_heading', 'Nota Penjualan — ' . $sale->no_nota)

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">NOTA PENJUALAN RESMI</div>
        <div class="text-[11px] text-slate-600 mt-0.5">Dicetak: {{ $printedAt ?? '-' }}</div>
    </div>

    <div class="border border-slate-300 rounded-lg p-3 mb-4 bg-slate-50/60">
        <table class="w-full text-[11px] text-slate-700">
            <tbody>
                <tr>
                    <td class="py-0.5 w-28 font-semibold text-slate-500">No. Nota</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-mono font-extrabold text-[#134E5E]">{{ $sale->no_nota }}</td>
                    <td class="py-0.5 w-28 font-semibold text-slate-500">Tanggal</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-semibold">{{ format_tanggal_id($sale->tanggal_transaksi, true) }}</td>
                </tr>
                <tr>
                    <td class="py-0.5 font-semibold text-slate-500">Konsumen</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-bold">{{ $sale->customer?->nama_lengkap ?? 'Pembeli Umum' }}</td>
                    <td class="py-0.5 font-semibold text-slate-500">Pembayaran</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-semibold">{{ $sale->paymentMethod?->nama ?? strtoupper($sale->tipe_pembayaran) }}</td>
                </tr>
                <tr>
                    <td class="py-0.5 font-semibold text-slate-500">Kasir</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5">{{ $sale->cashier?->name ?? '-' }}</td>
                    <td class="py-0.5 font-semibold text-slate-500">Agrinas / UMKM</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5">{{ rupiah($sale->total_agrinas) }} / {{ rupiah($sale->total_umkm) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <table class="w-full border-collapse text-[10.5px] mb-4">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-9">No</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Produk</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center w-20">Sumber</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Qty</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Harga</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-28">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sale->items as $idx => $it)
                <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 font-semibold text-slate-900">{{ $it->product?->nama }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $it->sumber_barang }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right">{{ number_format($it->qty, 0, ',', '.') }} {{ $it->product?->unit?->nama }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right">{{ rupiah($it->harga_satuan) }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-bold">{{ rupiah($it->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="bg-emerald-50/70">
                <td colspan="5" class="border border-slate-300 px-2 py-1.5 text-right font-extrabold text-[#134E5E]">TOTAL</td>
                <td class="border border-slate-300 px-2 py-1.5 text-right font-black text-slate-900">{{ rupiah($sale->total_grand) }}</td>
            </tr>
            @if($sale->tipe_pembayaran === 'tunai')
                <tr>
                    <td colspan="5" class="border border-slate-300 px-2 py-1 text-right text-slate-600">Uang Diterima / Kembali</td>
                    <td class="border border-slate-300 px-2 py-1 text-right text-slate-700">{{ rupiah($sale->uang_diterima) }} / {{ rupiah($sale->kembalian) }}</td>
                </tr>
            @endif
        </tfoot>
    </table>

    @if($sale->has_pupuk_subsidi)
        <div class="mb-4 text-[10.5px] bg-emerald-50 border border-emerald-200 rounded px-3 py-2 text-emerald-900">
            <strong>Penebusan Pupuk e-RDKK:</strong> {{ $sale->musim_tanam }} ({{ $sale->status_pengambilan_pupuk }})
            @if($sale->nama_pengambil) — Pengambil: {{ $sale->nama_pengambil }} @endif
        </div>
    @endif

    @if(!empty($pupukPhotoUrls))
        <div class="mb-4">
            <div class="text-[11px] font-bold text-[#134E5E] mb-2">Dokumentasi Penyerahan Pupuk e-RDKK:</div>
            <div class="flex flex-wrap gap-2">
                @foreach($pupukPhotoUrls as $uri)
                    <img src="{{ $uri }}" alt="Dokumentasi Pupuk" class="w-36 h-24 object-cover border border-slate-300 rounded">
                @endforeach
            </div>
        </div>
    @endif

    @if($sale->catatan)
        <div class="mb-4 text-[10.5px] text-slate-600 italic">Catatan: {{ $sale->catatan }}</div>
    @endif

    <div class="mt-6 flex items-end justify-between gap-6 text-[11px]">
        <div>
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Nota" class="w-16 h-16 border border-slate-200 rounded p-0.5 bg-white">
                <div class="text-[9px] text-slate-500 mt-1">QR Verifikasi Nota</div>
            @endif
        </div>
        <div class="text-center w-52">
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak($sale->tanggal_transaksi ?? now()) }}</div>
            <div class="text-slate-600">Kasir / Petugas Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $sale->cashier?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
