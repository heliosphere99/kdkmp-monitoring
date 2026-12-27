@extends('layouts.print-a4')

@section('title', 'Kertas Kerja Stock Opname Rak Display')
@section('back_url', route('rak.display.index', request()->except(['page', 'per_page'])))
@section('doc_heading', 'Cetak Kertas Kerja Stock Opname Barang Display Rak (A4)')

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
            KERTAS KERJA STOCK OPNAME BARANG DISPLAY RAK
        </div>
        <div class="text-[10.5px] text-slate-700 mt-1">
            <strong>Rak:</strong> {{ $filterInfo['rack'] }} &nbsp;|&nbsp;
            <strong>Sisi:</strong> {{ $filterInfo['side'] }} &nbsp;|&nbsp;
            <strong>Tingkat:</strong> {{ $filterInfo['level'] }}
            @if($filterInfo['q'] !== '-')
                &nbsp;|&nbsp; <strong>Filter:</strong> {{ $filterInfo['q'] }}
            @endif
        </div>
        <div class="text-[10px] text-slate-500 mt-0.5">
            Dicetak: {{ $printedAt }} &nbsp;&bull;&nbsp; Total Item: <strong>{{ $allItems->count() }} barang</strong>
        </div>
    </div>

    <table class="so-print-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">No</th>
                <th style="width: 15%;">Lokasi (Rak / Sisi / Tkt)</th>
                <th style="width: 11%;">Kode Barcode</th>
                <th style="width: 21%;">Nama Barang</th>
                <th style="width: 7%; text-align: center;">Satuan</th>
                <th style="width: 9%; text-align: right;">Harga Jual</th>
                <th style="width: 9%; text-align: center;">Exp. Terdekat</th>
                <th style="width: 7%; text-align: right;">Stok Sistem</th>
                <th style="width: 6%; text-align: center;">Stok Fisik</th>
                <th style="width: 5%; text-align: center;">Selisih</th>
                <th style="width: 6%; text-align: center;">Cek Exp / Paraf</th>
            </tr>
        </thead>
        <tbody>
            @forelse($allItems as $idx => $entry)
                @php
                    $product = $entry->product;
                    $rack = $entry->rack;
                    $fefo = $product ? ($fefoMap[$product->id] ?? null) : null;
                    $unitName = $product?->unit?->nama ?? 'Pcs';
                    $sysQty = (float) ($product?->stok_jual ?? 0);
                    $locs = $product ? ($productLocationsMap[$product->id] ?? []) : [];
                @endphp
                <tr class="{{ $idx % 2 === 1 ? 'so-stripe-row' : '' }}">
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td>
                        <div class="font-bold text-slate-900">{{ $rack?->name ?? '-' }}</div>
                        <div class="text-[8px] text-slate-600">Sisi {{ $entry->side }} &bull; Tkt {{ $entry->level_number }}</div>
                    </td>
                    <td class="font-mono text-[8px] text-slate-700">{{ $product?->barcode ?: ($product?->sku ?: '-') }}</td>
                    <td>
                        <div class="font-bold text-slate-900">{{ strtoupper((string) ($product?->nama ?? '-')) }}</div>
                        @if(!empty($product?->keterangan_kemasan))
                            <div class="text-[7.5px] text-slate-500">{{ $product->keterangan_kemasan }}</div>
                        @endif
                        @if(count($locs) > 1)
                            <div class="text-[7.5px] font-bold text-[#134E5E] mt-0.5">
                                Multi-lokasi ({{ count($locs) }} rak) &mdash; gabungkan fisik seluruh lokasi sebelum dikurangi Stok Sistem
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center;">{{ $unitName }}</td>
                    <td style="text-align: right; white-space: nowrap;">Rp {{ number_format((float) ($product?->harga_jual ?? 0), 0, ',', '.') }}</td>
                    <td style="text-align: center;">
                        @if($product?->tanpa_kadaluarsa)
                            <span>Non-Exp</span>
                        @elseif($fefo)
                            <div class="font-bold">{{ $fefo['date_formatted'] }}</div>
                        @else
                            <span>-</span>
                        @endif
                    </td>
                    <td style="text-align: right; font-weight: 700;">{{ number_format($sysQty, fmod($sysQty, 1) !== 0.0 ? 2 : 0, ',', '.') }}</td>
                    <td class="so-pen-cell" style="height: 22px;">&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" style="text-align: center; padding: 18px; color: #64748b;">
                        Tidak ada barang display pada filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @php
        $multiLocationSummary = collect($allItems)
            ->map(fn ($entry) => $entry->product)
            ->filter()
            ->unique('id')
            ->filter(fn ($p) => count($productLocationsMap[$p->id] ?? []) > 1)
            ->values();
    @endphp
    @if($multiLocationSummary->isNotEmpty())
        <div class="mt-4" style="break-inside: avoid; page-break-inside: avoid;">
            <div class="text-[10px] font-extrabold text-[#134E5E] uppercase mb-1">
                Rekap Gabungan Barang Multi-Lokasi ({{ $multiLocationSummary->count() }} Produk Tersebar di &gt; 1 Lokasi Rak)
            </div>
            <table class="so-print-table">
                <thead>
                    <tr>
                        <th style="width: 5%; text-align: center;">No</th>
                        <th style="width: 26%;">Nama Barang &amp; Barcode</th>
                        <th style="width: 39%;">Daftar Seluruh Lokasi Penempatan</th>
                        <th style="width: 10%; text-align: right;">Stok Sistem</th>
                        <th style="width: 10%; text-align: center;">Total Fisik Gabungan</th>
                        <th style="width: 10%; text-align: center;">Selisih Akhir</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($multiLocationSummary as $mIdx => $mp)
                        @php $mpLocs = $productLocationsMap[$mp->id] ?? []; @endphp
                        <tr>
                            <td style="text-align: center; font-weight: 700;">{{ $mIdx + 1 }}</td>
                            <td>
                                <div class="font-bold">{{ strtoupper((string) $mp->nama) }}</div>
                                <div class="font-mono text-[7.5px] text-slate-500">{{ $mp->barcode ?: ($mp->sku ?: '-') }}</div>
                            </td>
                            <td class="text-[8px]">{{ collect($mpLocs)->pluck('label')->implode(' | ') }}</td>
                            <td style="text-align: right; font-weight: 700;">{{ number_format((float) $mp->stok_jual, 0, ',', '.') }} {{ $mp->unit?->nama ?? 'Pcs' }}</td>
                            <td class="so-pen-cell" style="height: 22px;">&nbsp;</td>
                            <td>&nbsp;</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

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
