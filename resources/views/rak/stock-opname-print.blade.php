@extends('layouts.print-a4')

@section('title', 'Kertas Kerja Stock Opname Semua Produk Aktif')
@section('back_url', route('rak.display.index', array_merge(['tab' => 'stock-opname'], request()->except(['page', 'per_page']))))
@section('doc_heading', 'Cetak Kertas Kerja Stock Opname (A4)')

@section('a4_content')
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        .so-print-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 9px;
            line-height: 1.3;
        }
        .so-print-table th,
        .so-print-table td {
            border: 1px solid #94a3b8;
            padding: 4px 5px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .so-print-table th {
            background-color: #134E5E !important;
            color: #ffffff !important;
            font-weight: 700;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .so-pen-cell {
            background-color: #fffbeb !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .so-stripe-row {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    </style>

    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-3">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            KERTAS KERJA STOCK OPNAME &mdash; SEMUA PRODUK AKTIF
        </div>
        <div class="text-[10.5px] text-slate-700 mt-1">
            <strong>Status Rak:</strong> {{ $filterInfo['rack_status'] }} &nbsp;|&nbsp;
            <strong>Rak:</strong> {{ $filterInfo['rack'] }} &nbsp;|&nbsp;
            <strong>Kategori:</strong> {{ $filterInfo['kategori'] }}
            @if($filterInfo['q'] !== '-')
                &nbsp;|&nbsp; <strong>Filter:</strong> {{ $filterInfo['q'] }}
            @endif
        </div>
        <div class="text-[10px] text-slate-500 mt-0.5">
            Acuan Stok Sistem: <strong>Stok Jual / Etalase POS</strong> &nbsp;&bull;&nbsp;
            Dicetak: {{ $printedAt }} &nbsp;&bull;&nbsp;
            Total Produk: <strong>{{ $allProducts->count() }} barang</strong>
        </div>
    </div>

    <table class="so-print-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">No</th>
                <th style="width: 17%;">Lokasi Rak</th>
                <th style="width: 24%;">Identitas Barang</th>
                <th style="width: 15%;">Kemasan &amp; Harga Jual</th>
                <th style="width: 10%; text-align: right;">Stok Sistem</th>
                <th style="width: 9%; text-align: center;">Stok Fisik</th>
                <th style="width: 9%; text-align: center;">Selisih</th>
                <th style="width: 12%; text-align: center;">Keterangan / Paraf</th>
            </tr>
        </thead>
        <tbody>
            @forelse($allProducts as $idx => $product)
                @php
                    $rackItems = $product->relationLoaded('rackItems') ? $product->rackItems : collect();
                    $hasRack = $rackItems->isNotEmpty();
                    $unitName = $product->unit?->nama ?? 'Pcs';
                    $sysQty = (float) ($product->stok_jual ?? 0);
                    $gudangQty = (float) ($product->stok_gudang ?? 0);
                    $codeStr = (string) ($product->barcode ?: ($product->sku ?: '-'));
                @endphp
                <tr class="{{ $idx % 2 === 1 ? 'so-stripe-row' : '' }}">
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td>
                        @if($hasRack)
                            @foreach($rackItems as $ri)
                                <div class="font-bold text-slate-900" style="font-size: 8px;">
                                    {{ $ri->rack?->name ?? 'Rak' }} &bull; Sisi {{ $ri->side }} &bull; Tkt {{ $ri->level_number }}
                                </div>
                            @endforeach
                        @else
                            <span style="display:inline-block; padding: 1px 4px; border-radius: 4px; background: #fef3c7; color: #92400e; font-size: 7.5px; font-weight: 700;">
                                Belum disusun di rak
                            </span>
                        @endif
                    </td>
                    <td>
                        <div class="font-bold text-slate-900">{{ strtoupper((string) ($product->nama ?? '-')) }}</div>
                        <div class="font-mono text-[8px] text-slate-600">{{ $codeStr }}</div>
                    </td>
                    <td>
                        <div class="font-semibold text-slate-800">{{ $unitName }}</div>
                        @if(!empty($product->keterangan_kemasan))
                            <div class="text-[7.5px] text-slate-500">{{ $product->keterangan_kemasan }}</div>
                        @endif
                        <div class="font-bold text-[#134E5E] mt-0.5">Rp {{ number_format((float) ($product->harga_jual ?? 0), 0, ',', '.') }}</div>
                    </td>
                    <td style="text-align: right;">
                        <div class="font-bold">{{ number_format($sysQty, fmod($sysQty, 1) !== 0.0 ? 2 : 0, ',', '.') }} {{ $unitName }}</div>
                        <div class="text-[7.5px] text-slate-500">Gudang: {{ number_format($gudangQty, fmod($gudangQty, 1) !== 0.0 ? 2 : 0, ',', '.') }}</div>
                    </td>
                    <td class="so-pen-cell" style="height: 24px;">&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; padding: 18px; color: #64748b;">
                        Tidak ada produk aktif yang cocok dengan filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-6 grid grid-cols-2 gap-8 text-[10.5px] text-center" style="break-inside: avoid; page-break-inside: avoid;">
        <div>
            <div class="text-slate-600">Petugas Stock Opname / Pramuniaga,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? '( ........................................ )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Mengetahui, Manajer Gerai</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $managerName ?: '( ........................................ )' }}</div>
        </div>
    </div>

    <div class="mt-6 pt-2 border-t border-slate-200 flex items-center justify-between text-[9px] text-slate-500">
        <span>{{ kdkmp_setting('app_name', 'KDKMP Monitoring') }} v{{ kdkmp_app_version() }}</span>
        <span>Dicetak pada {{ $printedAt }}</span>
    </div>

    <script>
        window.addEventListener('load', function () {
            var imgs = Array.from(document.querySelectorAll('img')).map(function (img) {
                if (img.complete) return Promise.resolve();
                return new Promise(function (resolve) {
                    img.addEventListener('load', resolve, { once: true });
                    img.addEventListener('error', resolve, { once: true });
                });
            });
            var fontsReady = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();
            Promise.all([Promise.all(imgs), fontsReady]).then(function () {
                setTimeout(function () {
                    window.print();
                }, 250);
            });
        });
    </script>
@endsection
