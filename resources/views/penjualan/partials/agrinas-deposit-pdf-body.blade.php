@php
    $nomorSetoran = $transfer->displayNomorSetoran();
    $bankName = $transfer->displayBankName();
    $bankRek = $transfer->displayAccountNumber();
    $bankHolder = $transfer->displayAccountHolder();
    $parsedShift = is_array($aiRaw['parsed_shift'] ?? null) ? $aiRaw['parsed_shift'] : null;
    $aiWarnings = is_array($aiRaw['warnings'] ?? null) ? $aiRaw['warnings'] : [];
    $rightMetaHtml = '<div class="text-[9.5px] text-slate-500 leading-tight">'
        . '<div>Status Verifikasi: <strong class="uppercase text-slate-800">' . e($transfer->status_verifikasi) . '</strong></div>'
        . '<div>Status AI: <strong class="uppercase text-slate-800">' . e($transfer->aiStatusLabel()) . '</strong></div>'
        . '<div>Cetak: ' . e($printedAt ?? '-') . '</div>'
        . '</div>';
@endphp

<div class="border-2 border-slate-900">
    @include('public-share.partials.logo-header', [
        'compact' => true,
        'shareLogos' => $shareLogos,
        'identitas' => $identitas,
        'docTitle' => 'BUKTI SETORAN PENJUALAN AGRINAS',
        'docSubtitle' => 'No. Setoran: ' . $nomorSetoran,
        'rightMetaHtml' => $rightMetaHtml,
    ])

    <!-- Metadata Utama -->
    <table class="w-full border-collapse text-[10px] text-slate-900 border-b-2 border-slate-900">
        <tbody>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold w-36">Nomor Setoran</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-mono font-bold">{{ $nomorSetoran }}</td>
                <td class="px-2.5 py-1.5 font-semibold w-36 border-l border-slate-300">Tanggal Transfer</td>
                <td class="py-1.5 w-3 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $tanggalTransferStr }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Gerai KDKMP</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <div class="font-bold">{{ $geraiName }}</div>
                    <div class="text-[9px] text-slate-600">{{ $geraiAlamat }}</div>
                </td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Acuan Shift / Hari</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5 font-semibold">{{ $shiftInfo }}</td>
            </tr>
            <tr class="border-b border-slate-300">
                <td class="px-2.5 py-1.5 font-semibold">Rekening Tujuan</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <div class="font-bold">{{ $bankName }}</div>
                    <div class="font-mono text-[9.5px] font-bold">{{ $bankRek }}</div>
                    <div class="text-[9px] text-slate-600">a.n. {{ $bankHolder }}</div>
                </td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Nominal &amp; Referensi</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    <div class="text-xs font-extrabold text-[#134E5E]">{{ rupiah($transfer->nominal) }}</div>
                    <div class="text-[9px] font-mono text-slate-600">Ref: {{ $transfer->nomor_referensi ?: '-' }}</div>
                </td>
            </tr>
            <tr>
                <td class="px-2.5 py-1.5 font-semibold">Petugas Pencatat</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">{{ $transfer->creator?->name ?? '-' }}</td>
                <td class="px-2.5 py-1.5 font-semibold border-l border-slate-300">Validasi Petugas</td>
                <td class="py-1.5 text-center">:</td>
                <td class="px-2 py-1.5">
                    @if($transfer->user_validated_at)
                        <span class="font-bold text-emerald-700">✓ Tervalidasi</span> ({{ $transfer->validator?->name ?? '-' }} &bull; {{ format_tanggal_id($transfer->user_validated_at, true) }})
                    @else
                        <span class="text-slate-500">Belum ditandai validasi</span>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Tabel Rekonsiliasi 3-Arah -->
    <div class="p-3.5 space-y-3 text-[10px] text-slate-900">
        <div class="flex items-center justify-between gap-2">
            <div class="font-extrabold uppercase text-[10px] text-[#134E5E]">Ringkasan Rekonsiliasi 3-Arah (AI &amp; Sistem)</div>
            <span class="px-2 py-0.5 rounded border text-[9px] font-bold uppercase {{ $transfer->ai_verification_status === 'matched' ? 'bg-emerald-50 border-emerald-300 text-emerald-800' : ($transfer->ai_verification_status === 'mismatch' ? 'bg-rose-50 border-rose-300 text-rose-800' : 'bg-slate-100 border-slate-300 text-slate-700') }}">
                {{ $transfer->aiStatusLabel() }}
            </span>
        </div>

        <table class="w-full border-collapse border border-slate-400 text-[9.5px]">
            <thead>
                <tr class="bg-slate-100 text-slate-800">
                    <th class="border border-slate-400 px-2.5 py-1.5 text-left">1. Penjualan Agrinas (DB)</th>
                    <th class="border border-slate-400 px-2.5 py-1.5 text-left">2. Target Struk Close Shift (AI)</th>
                    <th class="border border-slate-400 px-2.5 py-1.5 text-left">3. Nominal Bukti Transfer (AI)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="border border-slate-300 px-2.5 py-2 font-extrabold text-xs">{{ $transfer->ai_db_amount !== null ? rupiah($transfer->ai_db_amount) : '-' }}</td>
                    <td class="border border-slate-300 px-2.5 py-2 font-extrabold text-xs">{{ $transfer->ai_close_shift_amount !== null ? rupiah($transfer->ai_close_shift_amount) : '-' }}</td>
                    <td class="border border-slate-300 px-2.5 py-2 font-extrabold text-xs">{{ $transfer->ai_transfer_amount !== null ? rupiah($transfer->ai_transfer_amount) : rupiah($transfer->nominal) }}</td>
                </tr>
            </tbody>
        </table>

        @if($parsedShift)
            <div class="grid grid-cols-4 gap-2 text-[9px] bg-slate-50 border border-slate-200 rounded p-2">
                <div>Saldo Awal: <strong>{{ rupiah($parsedShift['saldo_awal'] ?? 0) }}</strong></div>
                <div>Total Omset: <strong>{{ rupiah($parsedShift['total_omset'] ?? 0) }}</strong></div>
                <div>Tunai: <strong>{{ rupiah($parsedShift['total_tunai'] ?? 0) }}</strong></div>
                <div>Total Kas*: <strong>{{ rupiah($parsedShift['total_kas'] ?? 0) }}</strong></div>
                <div>QRIS: <strong>{{ rupiah($parsedShift['total_qris'] ?? 0) }}</strong></div>
                <div>Debit: <strong>{{ rupiah($parsedShift['total_debit'] ?? 0) }}</strong></div>
                <div>Split Bill: <strong>{{ rupiah($parsedShift['split_bill'] ?? 0) }}</strong></div>
                <div>Selisih Kas: <strong class="{{ abs((float) ($parsedShift['selisih'] ?? 0)) >= 0.01 ? 'text-rose-700' : 'text-emerald-700' }}">{{ rupiah($parsedShift['selisih'] ?? 0) }}</strong></div>
            </div>
            <div class="text-[8.5px] text-slate-500 italic">*Total Kas sudah termasuk Saldo Awal sehingga tidak dijadikan acuan nominal setoran.</div>
        @endif

        @if(!empty($aiWarnings))
            <div class="border border-amber-300 bg-amber-50 rounded p-2 text-[9.5px] text-amber-950 font-semibold">
                ⚠️ {{ implode(' | ', $aiWarnings) }}
            </div>
        @endif

        @if($showNotes && !empty($transfer->catatan))
            <div class="border border-slate-300 rounded p-2 bg-slate-50 text-[9.5px]">
                <strong>Catatan:</strong> {{ $transfer->catatan }}
            </div>
        @endif

        <!-- Referensi Dokumen Lampiran -->
        <div class="border border-slate-300 rounded p-2 bg-white text-[9.5px] space-y-1">
            <div class="font-bold text-[#134E5E]">Daftar Dokumen &amp; Lampiran Terverifikasi:</div>
            <div>• Struk Close Shift: <strong>{{ $docs['struk']['name'] ?? 'Tidak dilampirkan' }}</strong></div>
            <div>• SS Bukti Transfer: <strong>{{ $docs['bukti']['name'] ?? 'Tidak dilampirkan' }}</strong></div>
            <div>• Lampiran Pelengkap: <strong>{{ count($docs['extras'] ?? []) }} file</strong> @if(count($docs['legacy'] ?? []) > 0) &bull; Resi Lama: <strong>{{ count($docs['legacy']) }} file</strong> @endif</div>
        </div>
    </div>

    <!-- Blok Tanda Tangan & QR -->
    <div class="border-t-2 border-slate-900 px-6 py-5 grid grid-cols-12 items-end text-[11px] text-slate-900">
        <div class="col-span-5 text-center">
            <div class="font-semibold">Disetorkan Oleh,</div>
            <div class="h-14"></div>
            <div class="font-bold">({{ $transfer->creator?->name ?? '___________________' }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">Petugas Gerai KDKMP</div>
        </div>
        <div class="col-span-2 flex flex-col items-center justify-center">
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 border border-slate-300 rounded p-0.5 bg-white">
                <div class="text-[8px] text-slate-500 mt-0.5 text-center">QR Verifikasi</div>
            @endif
        </div>
        <div class="col-span-5 text-center">
            <div class="text-slate-700">{{ kdkmp_tempat_tanggal_cetak($transfer->tanggal_transfer ?? now()) }}</div>
            <div class="font-semibold">Mengetahui / Verifikator,</div>
            <div class="h-14"></div>
            <div class="font-bold">({{ $transfer->verifier?->name ?? '___________________' }})</div>
            <div class="text-[9.5px] text-slate-500 mt-0.5">Manajer Gerai KDKMP</div>
        </div>
    </div>
</div>
