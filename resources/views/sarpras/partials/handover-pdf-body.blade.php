@php
    $rightMetaHtml = '<div class="text-[9.5px] text-slate-500 leading-tight">'
        . '<div>Aktivitas: <strong class="uppercase text-slate-800">' . e($activityShortLabel) . '</strong></div>'
        . '<div>Total Item: <strong class="text-slate-800">' . e($handover->items->count()) . ' baris (' . e($totalQty) . ' unit)</strong></div>'
        . '<div>Cetak: ' . e($printedAt ?? '-') . '</div>'
        . '</div>';
@endphp

<div class="border-2 border-slate-900">
    @include('public-share.partials.logo-header', [
        'compact' => true,
        'shareLogos' => $shareLogos,
        'identitas' => $identitas,
        'docTitle' => 'BERITA ACARA SERAH TERIMA SARPRAS',
        'docSubtitle' => 'No. Dokumen: ' . $handover->nomor_dokumen,
        'rightMetaHtml' => $rightMetaHtml,
    ])

    <!-- Metadata 2 Kolom -->
    <table class="w-full border-collapse text-[10px] text-slate-900 border-b-2 border-slate-900">
        <tbody>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold w-36">Nomor Dokumen</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-mono font-bold">{{ $handover->nomor_dokumen }}</td>
                <td class="px-2.5 py-1.5 font-semibold w-36 border-l border-slate-300">Jenis Aktivitas</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-bold uppercase">{{ $activityLabel }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Hari, Tanggal &amp; Jam</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $hariStr }}, {{ $tanggalStr }} &bull; {{ $jamStr }}</td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">No. Surat Jalan / DO</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-mono">{{ $handover->nomor_referensi ?: '-' }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Gerai Tujuan</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <div class="font-bold">{{ $geraiName }}</div>
                    <div class="text-[9px] text-slate-600">{{ $geraiAlamat }} (WA: {{ $geraiWa }})</div>
                </td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Perusahaan / Vendor</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <div class="font-bold">{{ $handover->perusahaan_pengirim }}</div>
                    @if($handover->jenis_aktivitas === 'pengambilan' && $handover->asal_pengambilan)
                        <div class="text-[9px] text-slate-600">Asal: {{ $handover->asal_pengambilan }}</div>
                    @endif
                    @if($handover->plat_kendaraan_pengantar)
                        <div class="text-[9px] font-mono text-slate-600">Plat Pengantar: {{ $handover->plat_kendaraan_pengantar }}</div>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="px-2.5 py-1.5 font-semibold">Pengirim / Kurir</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <strong>{{ $handover->nama_kurir }}</strong>
                    <div class="text-[9px] font-mono text-slate-600">WA: {{ $handover->wa_kurir }}</div>
                </td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Diterima Oleh</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <strong>{{ $handover->nama_penerima }}</strong>
                    @if($handover->jabatan_penerima)
                        <span class="text-[9px] text-slate-600">({{ $handover->jabatan_penerima }})</span>
                    @endif
                    <div class="text-[9px] font-mono text-slate-600">WA: {{ $handover->wa_penerima }}</div>
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Banner Status QC -->
    <div class="px-3 py-1.5 text-[10px] font-extrabold border-b border-slate-400 {{ !empty($isQcDone) ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-950' }}">
        @if(!empty($isQcDone))
            STATUS: SUDAH DI-QC &mdash; {{ $qcTanggalStr }} @if(!empty($handover->nama_pemeriksa_qc)) | Pemeriksa: {{ $handover->nama_pemeriksa_qc }} @endif
        @else
            STATUS: BARANG DITERIMA &mdash; BELUM DI-QC (Belum dilakukan pemeriksaan fisik)
        @endif
    </div>

    <!-- Tabel Daftar Barang -->
    <div class="p-3.5 space-y-3 text-[10px] text-slate-900">
        <div class="font-extrabold uppercase text-[10px] text-[#134E5E]">Daftar Barang / Aset SARPRAS yang Diserahterimakan:</div>
        <table class="w-full border-collapse border border-slate-400 text-[9.5px]">
            <thead>
                <tr class="bg-slate-100 text-slate-800">
                    <th class="border border-slate-400 px-2 py-1.5 text-center w-8">No</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-left w-28">Kode Aset</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-left">Nama SARPRAS</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-left w-28">Unit / Plat</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-center w-12">Qty</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-left w-28">Kondisi</th>
                    <th class="border border-slate-400 px-2 py-1.5 text-left">Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($handover->items as $i => $it)
                    <tr>
                        <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $i + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 font-mono font-bold">{{ $it->kode_aset_snapshot }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 font-semibold">{{ $it->nama_aset_snapshot }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 font-mono">{{ $it->identitas_unit ?: '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-center font-bold">{{ $it->qty }}</td>
                        <td class="border border-slate-300 px-2 py-1.5 font-semibold">{{ $it->conditionLabel() }}</td>
                        <td class="border border-slate-300 px-2 py-1.5">{{ $it->catatan_item ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="bg-slate-50 font-bold">
                    <td colspan="4" class="border border-slate-400 px-2 py-1.5 text-right uppercase">Total Unit Diserahterimakan</td>
                    <td class="border border-slate-400 px-2 py-1.5 text-center font-extrabold">{{ $totalQty }}</td>
                    <td colspan="2" class="border border-slate-400 px-2 py-1.5 text-[9px] font-normal text-slate-600">{{ $handover->items->count() }} baris barang</td>
                </tr>
            </tfoot>
        </table>

        @if($showNotes && !empty($handover->keterangan))
            <div class="border border-slate-300 rounded p-2.5 bg-slate-50 text-[10px]">
                <strong>Keterangan Umum:</strong>
                <div class="whitespace-pre-line text-slate-700 mt-0.5 leading-relaxed">{{ $handover->keterangan }}</div>
            </div>
        @endif

        <p class="text-[9px] text-slate-500 italic">
            Catatan: Dokumen ini merupakan arsip Berita Acara Serah Terima fisik dan tidak mengubah saldo/jumlah pada Buku Induk Aset SARPRAS secara otomatis.
        </p>
    </div>

    <!-- Blok Tanda Tangan & QR -->
    <div class="border-t-2 border-slate-900 px-6 py-5 grid grid-cols-12 items-end text-[11px] text-slate-900">
        <div class="col-span-5 text-center">
            <div class="font-semibold">Pengirim / Kurir,</div>
            <div class="h-16"></div>
            <div class="font-bold">({{ $handover->nama_kurir }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">{{ $handover->perusahaan_pengirim }}</div>
        </div>
        <div class="col-span-2 flex flex-col items-center justify-center">
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 border border-slate-300 rounded p-0.5 bg-white">
                <div class="text-[8px] text-slate-500 mt-0.5 text-center">QR Verifikasi</div>
            @endif
        </div>
        <div class="col-span-5 text-center">
            <div class="text-slate-700">{{ kdkmp_tempat_tanggal_cetak($handover->tanggal_serah_terima ?? now()) }}</div>
            <div class="font-semibold">Penerima / Manajer Gerai,</div>
            <div class="h-16"></div>
            <div class="font-bold">({{ $handover->nama_penerima }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">{{ $handover->jabatan_penerima ?: 'Pengelola Gerai KDKMP' }}</div>
        </div>
    </div>
</div>

@if(!empty($photos))
    <div class="mt-4">
        <div class="text-[11px] font-bold text-[#134E5E] mb-1.5">Lampiran Foto Bukti Serah Terima ({{ count($photos) }} foto):</div>
        <div class="flex flex-wrap gap-2.5">
            @foreach($photos as $ph)
                <img src="{{ $ph['view_url'] }}" alt="{{ $ph['name'] }}" class="w-36 h-28 object-cover border border-slate-300 rounded">
            @endforeach
        </div>
    </div>
@endif
