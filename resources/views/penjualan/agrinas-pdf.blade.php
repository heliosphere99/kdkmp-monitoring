@extends('layouts.print-a4')
@section('title', 'Rekap Setoran Rekening Agrinas')
@section('back_url', route('penjualan.index', ['tab' => 'setoran-agrinas']))
@section('doc_heading', 'Rekap Setoran Rekening PT. Agrinas Pangan Nusantara')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">REKAPITULASI SETORAN DANA KE REKENING PT. AGRINAS PANGAN NUSANTARA</div>
        <div class="text-[11px] text-slate-600 mt-0.5">Dicetak: {{ $printedAt ?? '-' }}</div>
    </div>

    <div class="grid grid-cols-5 gap-2 mb-4 text-[10px]">
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-500">Total Omzet Agrinas</div>
            <div class="text-xs font-black text-[#134E5E] mt-0.5">{{ rupiah($totalOmzetAgrinas) }}</div>
        </div>
        <div class="border border-sky-200 rounded p-2 bg-sky-50/60">
            <div class="text-sky-800">Non-Tunai (Otomatis)</div>
            <div class="text-xs font-black text-sky-700 mt-0.5">{{ rupiah($totalNonTunaiAgrinas ?? 0) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-600">Tunai Wajib Setor</div>
            <div class="text-xs font-black text-slate-900 mt-0.5">{{ rupiah($totalTunaiAgrinas ?? $totalOmzetAgrinas) }}</div>
        </div>
        <div class="border border-emerald-200 rounded p-2 bg-emerald-50/60">
            <div class="text-emerald-800">Sudah Ditransfer (Tunai)</div>
            <div class="text-xs font-black text-[#16A34A] mt-0.5">{{ rupiah($totalDisetor) }}</div>
        </div>
        <div class="border border-amber-200 rounded p-2 bg-amber-50/60">
            <div class="text-amber-800">Tunai Belum Disetor</div>
            <div class="text-xs font-black text-amber-700 mt-0.5">{{ rupiah($selisih) }}</div>
        </div>
    </div>

    <table class="w-full border-collapse text-[10px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Tanggal Transfer</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Untuk Close Shift</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Bank Tujuan</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">No. Referensi</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right">Nominal</th>
                <th class="border border-slate-300 px-2 py-1.5 text-center">Status</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Petugas &amp; Bukti</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transfers as $idx => $t)
                <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }} align-top">
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ format_tanggal_id($t->tanggal_transfer, true) }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                        {{ $t->shiftReconciliation ? ($t->shiftReconciliation->shift_nama . ' (' . format_tanggal_id($t->shiftReconciliation->tanggal) . ')') : ($t->tanggal_shift ? format_tanggal_id($t->tanggal_shift) : '-') }}
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ $t->bank_tujuan }} ({{ $t->nomor_rekening ?: '-' }})</td>
                    <td class="border border-slate-300 px-2 py-1.5 font-mono">{{ $t->nomor_referensi ?: '-' }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-bold">{{ rupiah($t->nominal) }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-center font-semibold">{{ strtoupper($t->status_verifikasi) }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                        <div>{{ $t->creator?->name ?? '-' }}</div>
                        @if(!empty($t->photo_urls))
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach($t->photo_urls as $u)
                                    <img src="{{ $u }}" alt="Bukti Transfer" class="w-10 h-10 object-cover border border-slate-300 rounded">
                                @endforeach
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="border border-slate-300 px-3 py-6 text-center text-slate-400">Belum ada catatan setoran transfer ke rekening Agrinas.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Pengawas / Ketua Koperasi</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $identitas['nama_ketua'] ?? '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Manajer / Petugas Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
