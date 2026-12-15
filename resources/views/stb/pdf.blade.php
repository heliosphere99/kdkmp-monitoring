@extends('layouts.print-a4')
@section('title', 'Surat Terima Barang - ' . $stb->no_stb)
@section('back_url', route('stb.index'))
@section('doc_heading', 'Surat Terima Barang (STB) — ' . $stb->no_stb)

@section('a4_content')
    @php
        $logoUrl = $logos['kiri_url'] ?? $logos['utama_url'] ?? null;
        $minRows = 10;
        $emptyRowsCount = max(0, $minRows - count($formattedItems));
    @endphp

    <!-- Header Kotak Resmi Format SURAT TERIMA BARANG -->
    <div class="border-2 border-slate-900">
        <!-- Baris Judul & Logo -->
        <div class="grid grid-cols-12 items-center border-b-2 border-slate-900 px-3 py-2.5">
            <div class="col-span-3 flex items-center gap-2">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo" class="h-11 max-w-[120px] object-contain">
                @else
                    <div class="text-[10px] font-extrabold text-[#134E5E] leading-tight uppercase">
                        {{ $identitas['gerai_name'] ?? 'KDKMP' }}
                    </div>
                @endif
            </div>
            <div class="col-span-6 text-center">
                <div class="text-base font-black tracking-wider uppercase text-slate-900">SURAT TERIMA BARANG</div>
                <div class="text-[10px] font-mono text-slate-600 mt-0.5">No. STB: <strong>{{ $stb->no_stb }}</strong></div>
            </div>
            <div class="col-span-3 text-right text-[9.5px] text-slate-500">
                <div>Status QC: <strong class="uppercase text-slate-800">{{ $stb->qc_status }}</strong></div>
                <div>Cetak: {{ $printedAt ?? '-' }}</div>
            </div>
        </div>

        <!-- Blok Metadata 2 Kolom (No DO, No PO, Tanggal, Jam, Pengirim, Alamat Pengirim, Penerima) -->
        <table class="w-full border-collapse text-[11px] text-slate-900 border-b-2 border-slate-900">
            <tbody>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold w-32">No DO</td>
                    <td class="py-1 w-3 text-center">:</td>
                    <td class="px-2 py-1 font-mono font-bold">{{ $stb->no_do ?: '-' }}</td>
                    <td class="px-2.5 py-1 font-semibold w-32 border-l border-slate-300"></td>
                    <td class="py-1 w-3"></td>
                    <td class="px-2 py-1"></td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold">No PO</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-mono font-bold">{{ $stb->no_po ?: '-' }}</td>
                    <td class="px-2.5 py-1 font-semibold border-l border-slate-300"></td>
                    <td class="py-1"></td>
                    <td class="px-2 py-1"></td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold">Tanggal</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-semibold">{{ $tanggalStr ?? '-' }}</td>
                    <td class="px-2.5 py-1 font-semibold border-l border-slate-300">Jam</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-semibold">{{ $jamStr ?? '-' }}</td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold">Pengirim Barang</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-bold">{{ $stb->supplier?->nama ?? '-' }}</td>
                    <td class="px-2.5 py-1 font-semibold border-l border-slate-300">Alamat Pengirim</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1">{{ $stb->supplier?->alamat ?: '-' }}</td>
                </tr>
                <tr>
                    <td class="px-2.5 py-1 font-semibold">Penerima Barang</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-bold" colspan="4">{{ $stb->receiver?->name ?? '-' }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Tabel 7 Kolom: No | Nama Barang | Spesifikasi | Jumlah | Satuan | Kondisi | Keterangan -->
        <table class="w-full border-collapse text-[10.5px] text-slate-900">
            <thead>
                <tr class="bg-slate-100 border-b-2 border-slate-900">
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-9 font-extrabold">No</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-left font-extrabold">Nama Barang</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-left w-36 font-extrabold">Spesifikasi</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-16 font-extrabold">Jumlah</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-20 font-extrabold">Satuan</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-24 font-extrabold">Kondisi</th>
                    <th class="px-2 py-1.5 text-left w-44 font-extrabold">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($formattedItems as $idx => $item)
                    <tr class="border-b border-slate-400">
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-semibold">{{ $idx + 1 }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5">
                            <div class="font-bold">{{ $item['nama'] }}</div>
                            <div class="text-[9px] font-mono text-slate-500">{{ $item['sku'] }}</div>
                        </td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-[10px]">{{ $item['spesifikasi'] }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-extrabold text-[11px]">{{ $item['jumlah'] }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-bold">{{ $item['satuan'] }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center">{{ $item['kondisi'] }}</td>
                        <td class="px-2 py-1.5 text-[9.5px] leading-snug">
                            {{ $item['keterangan'] }}
                            @if(!empty($item['pos_qty_info']))
                                <div class="text-slate-500 font-semibold">(Stok POS: {{ $item['pos_qty_info'] }})</div>
                            @endif
                        </td>
                    </tr>
                @endforeach

                @for($b = 0; $b < $emptyRowsCount; $b++)
                    <tr class="border-b border-slate-300 h-6">
                        <td class="border-r border-slate-900 px-2 py-1 text-center text-slate-300">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="px-2 py-1">&nbsp;</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        <!-- Catatan Tambahan STB (jika ada) -->
        @if($stb->catatan)
            <div class="border-t-2 border-slate-900 px-3 py-2 text-[10px] bg-slate-50">
                <strong>Catatan Penerimaan:</strong>
                <div class="whitespace-pre-line text-slate-700 mt-0.5">{{ $stb->catatan }}</div>
            </div>
        @endif

        <!-- Blok Tanda Tangan: Dibuat Oleh & Diterima Oleh -->
        <div class="border-t-2 border-slate-900 px-6 py-5 grid grid-cols-12 items-end text-[11px] text-slate-900">
            <div class="col-span-5 text-center">
                <div class="font-semibold">Dibuat Oleh,</div>
                <div class="h-16"></div>
                <div class="font-bold">({{ $stb->supplier?->pic_nama ?: '___________________' }})</div>
                <div class="text-[9.5px] text-slate-500 mt-0.5">Pengirim / Pembuat DO</div>
            </div>
            <div class="col-span-2 flex flex-col items-center justify-center">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi STB" class="w-14 h-14 border border-slate-300 rounded p-0.5 bg-white">
                    <div class="text-[8px] text-slate-500 mt-0.5 text-center">QR Verifikasi</div>
                @endif
            </div>
            <div class="col-span-5 text-center">
                <div class="text-slate-700">{{ kdkmp_tempat_tanggal_cetak($stb->tanggal_terima ?? now()) }}</div>
                <div class="font-semibold">Diterima Oleh,</div>
                <div class="h-16"></div>
                <div class="font-bold">({{ $stb->receiver?->name ?? '___________________' }})</div>
                <div class="text-[9.5px] text-slate-500 mt-0.5">Petugas Gerai KDKMP</div>
            </div>
        </div>
    </div>

    @if(!empty($photoUrls))
        <div class="mt-4">
            <div class="text-[11px] font-bold text-[#134E5E] mb-2">Lampiran Foto Bukti Penerimaan:</div>
            <div class="flex flex-wrap gap-2.5">
                @foreach($photoUrls as $uri)
                    <img src="{{ $uri }}" alt="Bukti Penerimaan STB" class="w-36 h-28 object-cover border border-slate-300 rounded">
                @endforeach
            </div>
        </div>
    @endif
@endsection
