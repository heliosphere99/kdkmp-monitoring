@extends('public-share.layout')
@section('title', 'Berita Acara Kejadian - ' . $incident->kode_laporan)
@section('topbar_title', 'Berita Acara Kejadian / Kerusakan — ' . $incident->kode_laporan)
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

    <!-- Kartu Berita Acara Kejadian (TANPA estimasi kerugian & biaya perbaikan) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-5 sm:p-7 space-y-6">
        @php
            $priorityClass = match ($incident->prioritas) {
                'darurat' => 'bg-rose-100 border-rose-300 text-rose-800',
                'penting' => 'bg-amber-100 border-amber-300 text-amber-900',
                default => 'bg-teal-50 border-teal-200 text-[#134E5E]',
            };
        @endphp

        @include('public-share.partials.logo-header', [
            'compact' => false,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'Berita Acara Kejadian / Kerusakan — ' . $incident->kode_laporan,
            'statusBadgeHtml' => '<span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-extrabold ' . $priorityClass . '">' . e($priorityLabel) . ' &bull; ' . e($incident->status_penanganan) . '</span>',
        ])

        <!-- Metadata -->
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nomor Laporan &amp; Cakupan</div>
                <div class="font-mono font-extrabold text-sm text-[#134E5E] mt-0.5">{{ $incident->kode_laporan }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">{{ $scopeLabel }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Waktu Kejadian</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $tanggalStr }} &bull; {{ $jamStr }}</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Pelapor: <strong>{{ $incident->reporter?->name ?? '-' }}</strong></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Jenis &amp; Dampak Operasional</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $incident->jenis_kejadian }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">Dampak: <strong>{{ $impactLabel }}</strong></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 sm:col-span-2">
                <div class="text-[11px] font-semibold text-slate-500">Objek Aset / Lokasi Kejadian</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $incident->objectTitle() }}</div>
                @if($incident->identitas_unit)
                    <div class="text-[11px] text-[#134E5E] font-semibold mt-0.5">Identitas Unit Terdampak: <span class="font-mono">{{ $incident->identitas_unit }}</span></div>
                @endif
                @if($incident->bagian_atau_lokasi)
                    <div class="text-[11px] text-slate-600 mt-0.5">Bagian / Lokasi: {{ $incident->bagian_atau_lokasi }}</div>
                @endif
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Pihak Terkait / Koordinasi</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $incident->pihak_terkait ?: '-' }}</div>
                @if($tanggalSelesaiStr !== '-')
                    <div class="text-[11px] text-emerald-700 mt-0.5">Selesai: {{ $tanggalSelesaiStr }}</div>
                @endif
            </div>
        </div>

        <!-- Kronologi & Tindakan -->
        <div class="grid md:grid-cols-2 gap-4 text-xs">
            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-1.5">
                <div class="font-extrabold text-[#134E5E]">Kronologi / Deskripsi Kejadian</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $incident->deskripsi_kejadian }}</div>
            </div>
            <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-1.5">
                <div class="font-extrabold text-[#134E5E]">Tindakan Penanganan / Perbaikan</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $incident->tindakan_perbaikan ?: 'Belum ada tindakan yang dicatat.' }}</div>
            </div>
        </div>

        <!-- Catatan Tambahan (Hanya jika share_show_notes = true) -->
        @if($showNotes && !empty($incident->catatan))
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                <div class="font-extrabold text-slate-700 mb-1">Catatan Tambahan:</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $incident->catatan }}</div>
            </div>
        @endif

        <!-- Foto Sebelum & Sesudah (Zoom Lightbox + Download Satuan) -->
        @include('public-share.partials.photo-gallery', [
            'title' => 'Foto Bukti Sebelum / Kondisi Kejadian',
            'photos' => $photosBefore,
            'stbNo' => $incident->kode_laporan,
            'emptyMessage' => 'Tidak ada lampiran foto sebelum kejadian.',
        ])

        @include('public-share.partials.photo-gallery', [
            'title' => 'Foto Bukti Sesudah / Hasil Penanganan',
            'photos' => $photosAfter,
            'stbNo' => $incident->kode_laporan,
            'emptyMessage' => 'Belum ada lampiran foto sesudah penanganan.',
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
