@extends('layouts.print-a4')
@section('title', 'Bukti Pengeluaran - ' . $expense->proofNumber())
@section('back_url', route('operasional.index', ['tab' => 'pengeluaran']))
@section('doc_heading', 'Bukti Pengeluaran / Kuitansi Kas — ' . $expense->proofNumber())

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">
            BUKTI PENGELUARAN / KUITANSI KAS OPERASIONAL
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            No. Bukti: <strong class="font-mono text-slate-900">{{ $expense->proofNumber() }}</strong>
            &bull; Dicetak: {{ $printedAt }}
        </div>
    </div>

    <!-- Ringkasan Informasi Utama -->
    <div class="border-2 border-slate-800 rounded-lg overflow-hidden mb-4 text-[10.5px]">
        <table class="w-full border-collapse">
            <tbody>
                <tr class="border-b border-slate-300">
                    <td class="px-3 py-1.5 font-semibold bg-slate-50 w-40">Nomor Bukti</td>
                    <td class="px-3 py-1.5 font-mono font-bold text-slate-900">{{ $expense->proofNumber() }}</td>
                    <td class="px-3 py-1.5 font-semibold bg-slate-50 w-36 border-l border-slate-300">Asal Pencatatan</td>
                    <td class="px-3 py-1.5 font-bold">
                        @if($expense->auto_source === 'utility_log')
                            <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 border border-indigo-200 text-[9.5px]">Auto: Utilitas</span>
                        @elseif($expense->auto_source === 'fuel_log')
                            <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 border border-sky-200 text-[9.5px]">Auto: BBM</span>
                        @else
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-300 text-[9.5px]">Manual</span>
                        @endif
                    </td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-3 py-1.5 font-semibold bg-slate-50">Tanggal Transaksi</td>
                    <td class="px-3 py-1.5 font-semibold">{{ format_tanggal_id($expense->tanggal, true) }}</td>
                    <td class="px-3 py-1.5 font-semibold bg-slate-50 border-l border-slate-300">Kategori</td>
                    <td class="px-3 py-1.5 font-bold text-[#134E5E]">{{ $expense->category?->nama ?? '-' }}</td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-3 py-1.5 font-semibold bg-slate-50">Objek / Judul</td>
                    <td class="px-3 py-1.5 font-bold text-slate-900">{{ $meta['title'] }}</td>
                    <td class="px-3 py-1.5 font-semibold bg-slate-50 border-l border-slate-300">Sumber Dana</td>
                    <td class="px-3 py-1.5 font-bold">{{ $sumberLabel }}</td>
                </tr>
                <tr>
                    <td class="px-3 py-1.5 font-semibold bg-slate-50">Penanggung Jawab</td>
                    <td class="px-3 py-1.5 font-semibold">{{ $expense->penanggung_jawab }}</td>
                    <td class="px-3 py-1.5 font-semibold bg-slate-50 border-l border-slate-300">Dicatat Oleh</td>
                    <td class="px-3 py-1.5">{{ $expense->creator?->name ?? '-' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Kotak Nominal Keluar Kas -->
    <div class="mb-4 rounded-xl border-2 p-3.5 flex flex-wrap items-center justify-between gap-2 {{ $isVoucher ? 'border-purple-600 bg-purple-50/70' : 'border-[#134E5E] bg-teal-50/50' }}">
        <div>
            <div class="text-[10px] font-bold uppercase tracking-wide {{ $isVoucher ? 'text-purple-900' : 'text-[#134E5E]' }}">
                Nominal Keluar Kas
            </div>
            @if($isVoucher && !empty($meta['voucher_info']))
                <div class="text-[10px] text-purple-800 mt-0.5">
                    @if((float) ($meta['voucher_info']['nominal_nilai'] ?? 0) > 0)
                        Nilai Voucher / Bantuan: <strong>{{ rupiah((float) $meta['voucher_info']['nominal_nilai']) }}</strong>
                    @endif
                    @if(!empty($meta['voucher_info']['pemberi']))
                        &bull; Pemberi: <strong>{{ $meta['voucher_info']['pemberi'] }}</strong>
                    @endif
                </div>
            @elseif($expense->sumber_dana === 'dana_pribadi')
                <div class="text-[10px] text-amber-800 mt-0.5">
                    Status Reimburse: <strong>{{ $expense->reimburse_status === 'sudah' ? 'Sudah Reimburse' : 'Belum Reimburse' }}</strong>
                    @if($expense->reimburse_status === 'sudah' && $expense->reimburse_at)
                        ({{ format_tanggal_id($expense->reimburse_at, true) }})
                    @endif
                </div>
            @endif
        </div>
        <div class="text-right">
            @if($isVoucher && (float) $expense->nominal <= 0)
                <div class="text-lg font-black text-purple-800">Rp 0 (Voucher / Bantuan)</div>
                <div class="text-[9.5px] font-semibold text-purple-700">Tidak memotong saldo kas gerai</div>
            @else
                <div class="text-xl font-black text-[#134E5E]">{{ rupiah($expense->nominal) }}</div>
                @if($isVoucher)
                    <div class="text-[9.5px] font-semibold text-purple-700">Dicatat sebagai {{ $sumberLabel }}</div>
                @endif
            @endif
        </div>
    </div>

    <!-- Rincian Metadata Teknis (Utilitas / BBM / ID Pelanggan / Token Masked) -->
    @if(!empty($meta['extra_rows']))
        <div class="mb-4 break-inside-avoid">
            <div class="text-[10.5px] font-extrabold uppercase text-[#134E5E] mb-1.5">Rincian Teknis &amp; Referensi</div>
            <table class="w-full border-collapse text-[10px]">
                <tbody>
                    @foreach($meta['extra_rows'] as $row)
                        <tr>
                            <td class="border border-slate-300 px-2.5 py-1.5 font-semibold bg-slate-50 w-52">{{ $row['label'] }}</td>
                            <td class="border border-slate-300 px-2.5 py-1.5 {{ !empty($row['mono']) ? 'font-mono font-bold' : 'font-semibold' }} text-slate-900">{{ $row['value'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- Keterangan Lengkap -->
    <div class="mb-4 break-inside-avoid">
        <div class="text-[10.5px] font-extrabold uppercase text-[#134E5E] mb-1">Keterangan Lengkap</div>
        <div class="border border-slate-300 rounded-lg bg-slate-50/70 p-3 text-[10.5px] text-slate-800 whitespace-pre-line leading-relaxed">{{ $expense->keterangan ?: '-' }}</div>
    </div>

    <!-- Lampiran Foto Bukti (Lokal / Fallback Telegram Cloud) -->
    @if(!empty($notaPhotos) || !empty($reimbursePhotos))
        <div class="mb-4 space-y-3 break-inside-avoid">
            @if(!empty($notaPhotos))
                <div>
                    <div class="text-[10.5px] font-extrabold uppercase text-[#134E5E] mb-1.5">Lampiran Foto Nota / Struk</div>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach($notaPhotos as $np)
                            <div class="border border-slate-300 rounded-lg p-1.5 bg-white">
                                <img src="{{ $np['url'] }}" alt="{{ $np['label'] }}" class="w-full h-56 object-contain rounded bg-slate-50">
                                <div class="text-[9px] text-center text-slate-500 mt-1 font-semibold">{{ $np['label'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($reimbursePhotos))
                <div>
                    <div class="text-[10.5px] font-extrabold uppercase text-emerald-800 mb-1.5">Lampiran Foto Bukti Reimburse</div>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach($reimbursePhotos as $rp)
                            <div class="border border-emerald-300 rounded-lg p-1.5 bg-white">
                                <img src="{{ $rp['url'] }}" alt="{{ $rp['label'] }}" class="w-full h-56 object-contain rounded bg-emerald-50/30">
                                <div class="text-[9px] text-center text-emerald-700 mt-1 font-semibold">{{ $rp['label'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    <!-- Blok Tanda Tangan -->
    <div class="grid grid-cols-2 gap-8 mt-8 text-[11px] text-center break-inside-avoid">
        <div>
            <div>Petugas / Dibuat Oleh,</div>
            <div class="h-16"></div>
            <div class="font-bold underline text-slate-900">{{ $expense->penanggung_jawab ?: ($expense->creator?->name ?? 'Petugas') }}</div>
            <div class="text-[9.5px] text-slate-500">Penanggung Jawab Transaksi</div>
        </div>
        <div>
            <div>{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
            <div>Manajer / Disetujui Oleh,</div>
            <div class="h-12"></div>
            <div class="font-bold underline text-slate-900">{{ $managerName }}</div>
            <div class="text-[9.5px] text-slate-500">Manajer KDKMP</div>
        </div>
    </div>
@endsection
