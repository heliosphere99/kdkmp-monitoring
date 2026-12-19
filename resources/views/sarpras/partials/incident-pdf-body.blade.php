@php
    $rightMetaHtml = '<div class="text-[9.5px] text-slate-500 leading-tight">'
        . '<div>Status: <strong class="uppercase text-slate-800">' . e($incident->status_penanganan) . '</strong></div>'
        . '<div>Prioritas: <strong class="uppercase ' . ($incident->prioritas === 'darurat' ? 'text-rose-700' : 'text-slate-800') . '">' . e($priorityLabel) . '</strong></div>'
        . '<div>Cetak: ' . e($printedAt ?? '-') . '</div>'
        . '</div>';
@endphp

<div class="border-2 border-slate-900">
    @include('public-share.partials.logo-header', [
        'compact' => true,
        'shareLogos' => $shareLogos,
        'identitas' => $identitas,
        'docTitle' => 'BERITA ACARA KEJADIAN / KERUSAKAN',
        'docSubtitle' => 'No. Laporan: ' . $incident->kode_laporan,
        'rightMetaHtml' => $rightMetaHtml,
    ])

    <!-- Metadata 2 Kolom -->
    <table class="w-full border-collapse text-[10.5px] text-slate-900 border-b-2 border-slate-900">
        <tbody>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold w-36">Nomor Laporan</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-mono font-bold">{{ $incident->kode_laporan }}</td>
                <td class="px-2.5 py-1.5 font-semibold w-36 border-l border-slate-300">Cakupan Laporan</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-bold">{{ $scopeLabel }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Waktu Kejadian</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $tanggalStr }} &bull; {{ $jamStr }}</td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Jenis &amp; Prioritas</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-bold">{{ $incident->jenis_kejadian }} ({{ strtoupper($priorityLabel) }})</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Aset / Objek</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-bold">
                    @if($incident->asset)
                        {{ $incident->asset->nama_aset }} ({{ $incident->asset->kode_aset }})
                    @else
                        {{ $incident->bagian_atau_lokasi ?: 'Non-Aset / Fasilitas Gerai' }}
                    @endif
                    @if($incident->identitas_unit)
                        <div class="text-[9.5px] font-normal text-slate-700 mt-0.5">Identitas Unit: <span class="font-mono font-semibold">{{ $incident->identitas_unit }}</span></div>
                    @endif
                </td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Dampak Operasional</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $impactLabel }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Bagian / Lokasi</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">{{ $incident->bagian_atau_lokasi ?: ($incident->asset?->lokasi_penempatan ?: '-') }}</td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Pihak Terkait</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">{{ $incident->pihak_terkait ?: '-' }}</td>
            </tr>
            <tr>
                <td class="px-2.5 py-1.5 font-semibold">Pelapor</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $incident->reporter?->name ?? '-' }}</td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Status &amp; Selesai</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-bold">{{ $incident->status_penanganan }} @if($tanggalSelesaiStr !== '-') ({{ $tanggalSelesaiStr }}) @endif</td>
            </tr>
        </tbody>
    </table>

    <!-- Kronologi & Tindakan -->
    <div class="p-3.5 space-y-3 text-[10.5px] text-slate-900">
        <div>
            <div class="font-extrabold uppercase text-[10px] text-[#134E5E] mb-1">Kronologi / Deskripsi Kejadian:</div>
            <div class="border border-slate-300 rounded p-2.5 bg-slate-50/70 whitespace-pre-line leading-relaxed">{{ $incident->deskripsi_kejadian }}</div>
        </div>

        <div>
            <div class="font-extrabold uppercase text-[10px] text-[#134E5E] mb-1">Tindakan Penanganan / Perbaikan:</div>
            <div class="border border-slate-300 rounded p-2.5 bg-white whitespace-pre-line leading-relaxed">{{ $incident->tindakan_perbaikan ?: '-' }}</div>
        </div>

        @if(!empty($showFinancialInternal) && ($incident->estimasi_kerugian !== null || $incident->biaya_perbaikan !== null))
            <div class="grid grid-cols-2 gap-3 p-2.5 rounded border border-amber-300 bg-amber-50/60">
                <div>
                    <div class="text-[9.5px] font-bold text-amber-900">Estimasi Kerugian (Internal):</div>
                    <div class="font-extrabold text-xs text-slate-900">{{ $incident->estimasi_kerugian !== null ? rupiah($incident->estimasi_kerugian) : '-' }}</div>
                </div>
                <div>
                    <div class="text-[9.5px] font-bold text-amber-900">Biaya Perbaikan (Internal):</div>
                    <div class="font-extrabold text-xs text-slate-900">{{ $incident->biaya_perbaikan !== null ? rupiah($incident->biaya_perbaikan) : '-' }}</div>
                </div>
            </div>
        @endif

        @if($showNotes && !empty($incident->catatan))
            <div class="border border-slate-300 rounded p-2.5 bg-slate-50 text-[10px]">
                <strong>Catatan Tambahan:</strong>
                <div class="whitespace-pre-line text-slate-700 mt-0.5">{{ $incident->catatan }}</div>
            </div>
        @endif
    </div>

    <!-- Blok Tanda Tangan & QR -->
    <div class="border-t-2 border-slate-900 px-6 py-5 grid grid-cols-12 items-end text-[11px] text-slate-900">
        <div class="col-span-5 text-center">
            <div class="font-semibold">Dilaporkan Oleh,</div>
            <div class="h-16"></div>
            <div class="font-bold">({{ $incident->reporter?->name ?? '___________________' }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">Petugas Pelapor KDKMP</div>
        </div>
        <div class="col-span-2 flex flex-col items-center justify-center">
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 border border-slate-300 rounded p-0.5 bg-white">
                <div class="text-[8px] text-slate-500 mt-0.5 text-center">QR Verifikasi</div>
            @endif
        </div>
        <div class="col-span-5 text-center">
            <div class="text-slate-700">{{ kdkmp_tempat_tanggal_cetak($incident->tanggal_kejadian ?? now()) }}</div>
            <div class="font-semibold">Mengetahui / Verifikator,</div>
            <div class="h-16"></div>
            <div class="font-bold">({{ $incident->handler?->name ?? '___________________' }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">Manajer / Pengelola Gerai</div>
        </div>
    </div>
</div>

@if(!empty($photosBefore) || !empty($photosAfter))
    <div class="mt-4 space-y-3">
        @if(!empty($photosBefore))
            <div>
                <div class="text-[11px] font-bold text-[#134E5E] mb-1.5">Lampiran Foto Sebelum / Kondisi Kejadian:</div>
                <div class="flex flex-wrap gap-2.5">
                    @foreach($photosBefore as $ph)
                        <img src="{{ $ph['view_url'] }}" alt="{{ $ph['name'] }}" class="w-36 h-28 object-cover border border-slate-300 rounded">
                    @endforeach
                </div>
            </div>
        @endif
        @if(!empty($photosAfter))
            <div>
                <div class="text-[11px] font-bold text-emerald-800 mb-1.5">Lampiran Foto Sesudah / Hasil Penanganan:</div>
                <div class="flex flex-wrap gap-2.5">
                    @foreach($photosAfter as $ph)
                        <img src="{{ $ph['view_url'] }}" alt="{{ $ph['name'] }}" class="w-36 h-28 object-cover border border-emerald-300 rounded">
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endif
