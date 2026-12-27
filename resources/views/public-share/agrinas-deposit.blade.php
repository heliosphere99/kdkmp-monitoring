@extends('public-share.layout')
@section('title', 'Bukti Setoran Agrinas - ' . $transfer->displayNomorSetoran())
@section('topbar_title', 'Bukti Setoran Agrinas — ' . $transfer->displayNomorSetoran())
@section('pdf_url', $pdfUrl)

@section('content')
    @php
        $nomorSetoran = $transfer->displayNomorSetoran();
        $parsedShift = is_array($aiRaw['parsed_shift'] ?? null) ? $aiRaw['parsed_shift'] : null;
        $aiWarnings = is_array($aiRaw['warnings'] ?? null) ? $aiRaw['warnings'] : [];
        $aiStatusClass = match ($transfer->ai_verification_status) {
            'matched' => 'bg-emerald-100 border-emerald-300 text-emerald-800',
            'mismatch' => 'bg-rose-100 border-rose-300 text-rose-800',
            'error' => 'bg-amber-100 border-amber-300 text-amber-900',
            default => 'bg-slate-100 border-slate-300 text-slate-700',
        };
    @endphp

    <!-- Banner Masa Berlaku -->
    <div class="rounded-2xl border {{ !empty($shareMeta['is_unlimited']) ? 'border-emerald-200 bg-emerald-50/80 text-emerald-900' : 'border-amber-200 bg-amber-50/90 text-amber-950' }} px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs shadow-2xs">
        <div class="flex items-center gap-2 font-semibold">
            <span class="text-base leading-none">⏳</span>
            <span>{{ $shareMeta['expiry_banner'] ?? 'Tautan publik aktif.' }}</span>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-white/90 border border-black/10 text-[11px] font-extrabold shrink-0">
            Sisa Aktif: {{ $shareMeta['remaining_label'] ?? '-' }}
        </span>
    </div>

    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-5 sm:p-7 space-y-6">
        @include('public-share.partials.logo-header', [
            'compact' => false,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'Bukti Setoran Penjualan Agrinas — ' . $nomorSetoran,
            'statusBadgeHtml' => '<span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-extrabold ' . $aiStatusClass . '">' . e($transfer->aiStatusLabel()) . '</span>',
        ])

        <!-- Grid Metadata -->
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nomor Setoran &amp; Referensi</div>
                <div class="font-mono font-extrabold text-sm text-[#134E5E] mt-0.5">{{ $nomorSetoran }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">Ref: <span class="font-mono">{{ $transfer->nomor_referensi ?: '-' }}</span></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Tanggal Transfer &amp; Shift</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $tanggalTransferStr }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">{{ $shiftInfo }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Rekening Tujuan Resmi Agrinas</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $transfer->displayBankName() }}</div>
                <div class="font-mono font-extrabold text-[#134E5E]">{{ $transfer->displayAccountNumber() }}</div>
                <div class="text-[11px] text-slate-600">a.n. {{ $transfer->displayAccountHolder() }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nominal Setoran</div>
                <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ rupiah($transfer->nominal) }}</div>
                <div class="text-[11px] text-slate-500">Status: <strong class="uppercase">{{ $transfer->status_verifikasi }}</strong></div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 sm:col-span-2">
                <div class="text-[11px] font-semibold text-slate-500">Gerai &amp; Validasi Petugas</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $geraiName }} — {{ $geraiAlamat }}</div>
                <div class="text-[11px] text-slate-600 mt-0.5">
                    @if($transfer->user_validated_at)
                        <span class="font-bold text-emerald-700">✓ Divalidasi oleh {{ $transfer->validator?->name ?? '-' }}</span> pada {{ format_tanggal_id($transfer->user_validated_at, true) }}
                    @else
                        Pencatat: {{ $transfer->creator?->name ?? '-' }}
                    @endif
                </div>
            </div>
        </div>

        <!-- Hasil Rekonsiliasi AI 3-Arah -->
        <div class="rounded-2xl border border-slate-200 p-4 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-extrabold text-[#134E5E]">Hasil Rekonsiliasi 3-Arah (AI &amp; Database)</h2>
                <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-bold {{ $aiStatusClass }}">{{ $transfer->aiStatusLabel() }}</span>
            </div>
            <div class="grid sm:grid-cols-3 gap-3">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10.5px] text-slate-500">1. Penjualan DB</div>
                    <div class="text-base font-black text-slate-800 mt-0.5">{{ $transfer->ai_db_amount !== null ? rupiah($transfer->ai_db_amount) : '-' }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10.5px] text-slate-500">2. Target Struk Close Shift (AI)</div>
                    <div class="text-base font-black text-slate-800 mt-0.5">{{ $transfer->ai_close_shift_amount !== null ? rupiah($transfer->ai_close_shift_amount) : '-' }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10.5px] text-slate-500">3. Nominal Transfer (AI)</div>
                    <div class="text-base font-black text-[#134E5E] mt-0.5">{{ $transfer->ai_transfer_amount !== null ? rupiah($transfer->ai_transfer_amount) : rupiah($transfer->nominal) }}</div>
                </div>
            </div>

            @if($parsedShift)
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px] bg-slate-50/70 rounded-xl p-3 border border-slate-200/70">
                    <div>Saldo Awal: <strong>{{ rupiah($parsedShift['saldo_awal'] ?? 0) }}</strong></div>
                    <div>Total Omset: <strong>{{ rupiah($parsedShift['total_omset'] ?? 0) }}</strong></div>
                    <div>Total Tunai: <strong>{{ rupiah($parsedShift['total_tunai'] ?? 0) }}</strong></div>
                    <div>Total Kas*: <strong>{{ rupiah($parsedShift['total_kas'] ?? 0) }}</strong></div>
                    <div>Total QRIS: <strong>{{ rupiah($parsedShift['total_qris'] ?? 0) }}</strong></div>
                    <div>Total Debit: <strong>{{ rupiah($parsedShift['total_debit'] ?? 0) }}</strong></div>
                    <div>Split Bill: <strong>{{ rupiah($parsedShift['split_bill'] ?? 0) }}</strong></div>
                    <div>Selisih Kas: <strong class="{{ abs((float) ($parsedShift['selisih'] ?? 0)) >= 0.01 ? 'text-rose-700' : 'text-emerald-700' }}">{{ rupiah($parsedShift['selisih'] ?? 0) }}</strong></div>
                </div>
            @endif

            @if(!empty($aiWarnings))
                <div class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-amber-950 font-semibold">
                    ⚠️ {{ implode(' | ', $aiWarnings) }}
                </div>
            @endif
        </div>

        <!-- 2 Dokumen Utama -->
        <div class="grid md:grid-cols-2 gap-4 text-xs">
            @foreach([['title' => 'Struk Close Shift', 'doc' => $docs['struk']], ['title' => 'SS Bukti Transfer', 'doc' => $docs['bukti']]] as $slot)
                <div class="rounded-2xl border border-slate-200 overflow-hidden bg-slate-50 flex flex-col">
                    <div class="px-4 py-2.5 bg-white border-b border-slate-200 font-extrabold text-[#134E5E]">{{ $slot['title'] }}</div>
                    @if(!empty($slot['doc']))
                        <div class="p-4 flex-1 flex flex-col justify-between gap-3">
                            @if($slot['doc']['is_pdf'])
                                <div class="rounded-xl border border-slate-200 bg-white p-6 text-center space-y-2">
                                    <div class="text-3xl">📄</div>
                                    <div class="font-bold text-slate-700 truncate">{{ $slot['doc']['name'] }}</div>
                                    <div class="text-[11px] text-slate-400">Dokumen PDF</div>
                                </div>
                            @else
                                <div class="aspect-[4/3] bg-white rounded-xl border border-slate-200 overflow-hidden cursor-zoom-in"
                                     @click="window.openLightbox?.(@js($slot['doc']['view_url']), @js($slot['title'].' — '.$slot['doc']['name']))">
                                    <img src="{{ $slot['doc']['view_url'] }}" alt="{{ $slot['doc']['name'] }}" class="w-full h-full object-contain">
                                </div>
                            @endif
                            <div class="flex gap-2">
                                <a href="{{ $slot['doc']['view_url'] }}" target="_blank" class="flex-1 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-center">Lihat</a>
                                <a href="{{ $slot['doc']['download_url'] }}" class="flex-1 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold text-center">⬇ Unduh</a>
                            </div>
                        </div>
                    @else
                        <div class="p-6 text-center text-slate-400">Tidak ada berkas {{ strtolower($slot['title']) }}.</div>
                    @endif
                </div>
            @endforeach
        </div>

        <!-- Lampiran Pelengkap -->
        @php $allExtras = array_merge($docs['extras'] ?? [], $docs['legacy'] ?? []); @endphp
        @if(!empty($allExtras))
            <div class="space-y-3 text-xs">
                <h2 class="text-sm font-extrabold text-slate-800">Lampiran Pelengkap ({{ count($allExtras) }} file)</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                    @foreach($allExtras as $ex)
                        <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden flex flex-col justify-between">
                            @if($ex['is_pdf'])
                                <div class="p-6 text-center bg-slate-50">
                                    <div class="text-2xl">📄</div>
                                    <div class="text-[11px] text-slate-500 mt-1">PDF</div>
                                </div>
                            @else
                                <div class="aspect-[4/3] bg-slate-100 cursor-zoom-in overflow-hidden"
                                     @click="window.openLightbox?.(@js($ex['view_url']), @js($ex['name']))">
                                    <img src="{{ $ex['view_url'] }}" alt="{{ $ex['name'] }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-3 space-y-2">
                                <div class="font-bold text-slate-700 truncate" title="{{ $ex['name'] }}">{{ $ex['name'] }}</div>
                                <div class="flex gap-2">
                                    <a href="{{ $ex['view_url'] }}" target="_blank" class="flex-1 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-center">Buka</a>
                                    <a href="{{ $ex['download_url'] }}" class="flex-1 py-1.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold text-center">⬇ Unduh</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($showNotes && !empty($transfer->catatan))
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                <div class="font-extrabold text-slate-700 mb-1">Catatan:</div>
                <div class="whitespace-pre-line text-slate-700">{{ $transfer->catatan }}</div>
            </div>
        @endif

        <!-- Footer QR & PDF -->
        <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 rounded-xl border border-slate-200 p-0.5 bg-white shrink-0">
                @endif
                <div class="text-xs text-slate-600">
                    <div class="font-bold text-slate-800">Tautan Bukti Setoran Resmi</div>
                    <div class="text-[11px] text-slate-500">Dokumen dapat diunduh dalam format PDF A4 siap cetak.</div>
                </div>
            </div>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold shadow-xs transition">
                📄 Unduh / Cetak PDF A4
            </a>
        </div>
    </div>
@endsection
