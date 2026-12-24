@extends('public-share.layout')
@section('title', 'BAST SARPRAS - ' . $handover->nomor_dokumen)
@section('topbar_title', 'Berita Acara Serah Terima SARPRAS — ' . $handover->nomor_dokumen)
@section('pdf_url', $pdfUrl)

@section('content')
    <!-- Banner Info Masa Berlaku -->
    <div class="rounded-2xl border {{ !empty($shareMeta['is_unlimited']) ? 'border-emerald-200 bg-emerald-50/80 text-emerald-900' : 'border-amber-200 bg-amber-50/90 text-amber-950' }} px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs shadow-2xs">
        <div class="flex items-center gap-2 font-semibold">
            <span class="text-base leading-none">⏳</span>
            <span>{{ $shareMeta['expiry_banner'] ?? 'Tautan publik aktif.' }}</span>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-white/90 border border-black/10 text-[11px] font-extrabold shrink-0">
            Sisa Aktif: {{ $shareMeta['remaining_label'] ?? '-' }}
        </span>
    </div>

    <!-- Banner Status QC -->
    <div class="rounded-2xl border px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs shadow-2xs {{ !empty($isQcDone) ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-amber-300 bg-amber-50 text-amber-950' }}">
        <div class="flex items-center gap-2 font-extrabold">
            <span class="text-base leading-none">{{ !empty($isQcDone) ? '✅' : '⏳' }}</span>
            @if(!empty($isQcDone))
                <span>STATUS: SUDAH DI-QC</span>
            @else
                <span>STATUS: BARANG DITERIMA — BELUM DI-QC</span>
            @endif
        </div>
        <span class="text-[11px] font-semibold">
            @if(!empty($isQcDone))
                {{ $qcTanggalStr }} @if(!empty($handover->nama_pemeriksa_qc)) &bull; Pemeriksa: <strong>{{ $handover->nama_pemeriksa_qc }}</strong> @endif
            @else
                Menunggu pemeriksaan fisik / pembaruan hasil QC
            @endif
        </span>
    </div>

    <!-- Kartu Berita Acara (TANPA harga/nominal aset) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-5 sm:p-7 space-y-6">
        @php
            $actClass = $handover->jenis_aktivitas === 'pengambilan'
                ? 'bg-amber-100 border-amber-300 text-amber-900'
                : 'bg-emerald-100 border-emerald-300 text-emerald-800';
        @endphp

        @include('public-share.partials.logo-header', [
            'compact' => false,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'Berita Acara Serah Terima SARPRAS — ' . $handover->nomor_dokumen,
            'statusBadgeHtml' => '<span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-extrabold ' . $actClass . '">' . e($activityLabel) . '</span>',
        ])

        <!-- Metadata -->
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nomor Dokumen &amp; Referensi</div>
                <div class="font-mono font-extrabold text-sm text-[#134E5E] mt-0.5">{{ $handover->nomor_dokumen }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">SJ/DO/Resi: <span class="font-mono font-semibold">{{ $handover->nomor_referensi ?: '-' }}</span></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Hari, Tanggal &amp; Jam</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $hariStr }}, {{ $tanggalStr }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">Pukul: <strong>{{ $jamStr }}</strong></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Gerai KDKMP</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $geraiName }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">{{ $geraiAlamat }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 sm:col-span-2 lg:col-span-2">
                <div class="text-[11px] font-semibold text-slate-500">Pihak Pengirim / Vendor / Kurir</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $handover->perusahaan_pengirim }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">
                    Kurir: <strong>{{ $handover->nama_kurir }}</strong> (WA: <span class="font-mono">{{ $handover->wa_kurir }}</span>)
                    @if($handover->plat_kendaraan_pengantar)
                        &bull; Plat: <span class="font-mono font-semibold">{{ $handover->plat_kendaraan_pengantar }}</span>
                    @endif
                </div>
                @if($handover->jenis_aktivitas === 'pengambilan' && $handover->asal_pengambilan)
                    <div class="text-[11px] text-amber-800 mt-0.5">Asal Pengambilan: <strong>{{ $handover->asal_pengambilan }}</strong></div>
                @endif
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Diterima Oleh</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $handover->nama_penerima }}</div>
                @if($handover->jabatan_penerima)
                    <div class="text-[11px] text-slate-600">{{ $handover->jabatan_penerima }}</div>
                @endif
                <div class="text-[11px] text-slate-600 mt-0.5">WA: <span class="font-mono">{{ $handover->wa_penerima }}</span></div>
            </div>
        </div>

        <!-- Daftar Barang -->
        <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-extrabold text-[#134E5E]">Daftar Barang / Aset SARPRAS</h2>
                <span class="px-2.5 py-1 rounded-full bg-teal-50 border border-teal-200 text-[#134E5E] text-[11px] font-bold">
                    {{ $handover->items->count() }} Baris &bull; {{ $totalQty }} Unit
                </span>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700 border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2.5 text-center w-10">No</th>
                            <th class="px-3 py-2.5 text-left">Kode Aset</th>
                            <th class="px-3 py-2.5 text-left">Nama SARPRAS</th>
                            <th class="px-3 py-2.5 text-left">Unit / Plat</th>
                            <th class="px-3 py-2.5 text-center">Qty</th>
                            <th class="px-3 py-2.5 text-left">Kondisi</th>
                            <th class="px-3 py-2.5 text-left">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($handover->items as $i => $it)
                            @php
                                $condClass = match ($it->kondisi) {
                                    'baik' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'belum_qc' => 'bg-amber-50 text-amber-900 border-amber-300',
                                    'rusak_ringan' => 'bg-yellow-50 text-yellow-800 border-yellow-300',
                                    'rusak_berat' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-orange-50 text-orange-800 border-orange-200',
                                };
                            @endphp
                            <tr>
                                <td class="px-3 py-2.5 text-center text-slate-500">{{ $i + 1 }}</td>
                                <td class="px-3 py-2.5 font-mono font-bold text-[#134E5E] whitespace-nowrap">{{ $it->kode_aset_snapshot }}</td>
                                <td class="px-3 py-2.5 font-bold text-slate-800">{{ $it->nama_aset_snapshot }}</td>
                                <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap">{{ $it->identitas_unit ?: '-' }}</td>
                                <td class="px-3 py-2.5 text-center font-extrabold text-slate-900">{{ $it->qty }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $condClass }}">
                                        {{ $it->conditionLabel() }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-slate-600">{{ $it->catatan_item ?: '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Keterangan Umum -->
        @if($showNotes && !empty($handover->keterangan))
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                <div class="font-extrabold text-slate-700 mb-1">Keterangan Umum:</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $handover->keterangan }}</div>
            </div>
        @endif

        <!-- Foto Bukti -->
        @include('public-share.partials.photo-gallery', [
            'title' => 'Foto Bukti Serah Terima',
            'photos' => $photos,
            'stbNo' => $handover->nomor_dokumen,
            'emptyMessage' => 'Tidak ada lampiran foto bukti serah terima.',
        ])

        <!-- Bar Bawah Cetak & QR -->
        <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 rounded-xl border border-slate-200 p-0.5 bg-white shrink-0">
                @endif
                <div class="text-xs text-slate-600">
                    <div class="font-bold text-slate-800">Tautan Berita Acara Resmi</div>
                    <div class="text-[11px] text-slate-500">Dokumen ini dapat diunduh sebagai PDF A4 siap cetak.</div>
                </div>
            </div>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold shadow-xs transition">
                📄 Unduh / Cetak PDF A4
            </a>
        </div>
    </div>
@endsection
