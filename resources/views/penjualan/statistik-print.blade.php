@extends('layouts.print-a4')
@section('title', 'Statistik & Perbandingan Penjualan')
@section('back_url', route('penjualan.index', array_merge(['tab' => 'statistik'], request()->query())))
@section('doc_heading', 'Statistik & Perbandingan Penjualan')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            LAPORAN STATISTIK &amp; PERBANDINGAN PENJUALAN ({{ strtoupper($summary['periode'] ?? 'BULANAN') }})
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Periode Utama: <span class="font-bold text-[#134E5E]">{{ $summary['primary_label'] ?? '-' }}</span>
            vs Pembanding: <span class="font-bold">{{ $summary['compare_label'] ?? '-' }}</span>
            @if(!empty($sumber)) &bull; Sumber: {{ $sumber }} @endif
            @if(!empty($tipePembayaran)) &bull; Pembayaran: {{ strtoupper($tipePembayaran) }} @endif
            &bull; Dicetak: {{ $printedAt ?? '-' }}
        </div>
    </div>

    <div class="grid grid-cols-4 gap-2 mb-4 text-[10px]">
        <div class="border border-emerald-300 rounded p-2.5 bg-emerald-50/60">
            <div class="text-emerald-800">Total Omzet {{ $summary['primary_label'] ?? '' }}</div>
            <div class="text-sm font-black text-[#16A34A]">{{ $summary['total_omzet_rp'] ?? rupiah(0) }}</div>
            <div class="text-slate-600">{{ number_format($summary['total_transaksi'] ?? 0) }} nota &bull; {{ $summary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Pembanding ({{ $summary['compare_label'] ?? '' }})</div>
            <div class="text-sm font-black text-slate-800">{{ $summary['compare_total_omzet_rp'] ?? rupiah(0) }}</div>
            <div class="font-bold {{ ($summary['growth_pct'] ?? 0) > 0 ? 'text-emerald-700' : (($summary['growth_pct'] ?? 0) < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                Growth: {{ ($summary['growth_pct'] ?? 0) > 0 ? '+' : '' }}{{ number_format((float) ($summary['growth_pct'] ?? 0), 2, ',', '.') }}%
            </div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Tunai / Non-Tunai</div>
            <div class="font-bold text-emerald-700">Tunai: {{ $summary['total_tunai_rp'] ?? rupiah(0) }}</div>
            <div class="font-bold text-sky-700">Non-Tunai: {{ $summary['total_non_tunai_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2.5 bg-slate-50">
            <div class="text-slate-500">Puncak Penjualan</div>
            <div class="font-bold text-[#134E5E]">{{ $summary['peak_label'] ?? '-' }}</div>
            <div class="font-black text-amber-700">{{ $summary['peak_omzet_rp'] ?? rupiah(0) }}</div>
        </div>
    </div>

    <!-- Grafik SVG Sumbu X (Tanggal / Bulan) untuk Cetak A4 -->
    @php
        $count = max(1, count($rows));
        $maxVal = (float) ($summary['max_chart_val'] ?? 1);
        $svgW = 720;
        $svgH = 210;
        $padL = 62;
        $padR = 12;
        $padT = 16;
        $padB = 34;
        $plotW = $svgW - $padL - $padR;
        $plotH = $svgH - $padT - $padB;
        $slotW = $plotW / $count;
        $barW = max(4, min(16, $slotW * 0.36));
    @endphp
    <div class="border border-slate-300 rounded p-2.5 mb-4">
        <div class="flex justify-between items-center text-[10px] mb-1.5">
            <span class="font-extrabold text-[#134E5E]">Grafik Sumbu X: {{ $summary['axis_title'] ?? '' }}</span>
            <span>
                <span class="font-bold text-[#16A34A]">&#9632; {{ $summary['primary_label'] ?? '' }}</span>
                &nbsp;&nbsp;
                <span class="font-bold text-amber-500">&#9632; {{ $summary['compare_label'] ?? '' }}</span>
            </span>
        </div>
        <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" class="w-full h-auto">
            @for($step = 0; $step <= 4; $step++)
                @php
                    $val = ($maxVal / 4) * $step;
                    $y = $padT + $plotH - (($plotH / 4) * $step);
                    $shortVal = $val >= 1000000
                        ? number_format($val / 1000000, 1, ',', '.') . ' jt'
                        : ($val >= 1000 ? number_format($val / 1000, 0, ',', '.') . ' rb' : number_format($val, 0, ',', '.'));
                @endphp
                <line x1="{{ $padL }}" y1="{{ round($y, 1) }}" x2="{{ $svgW - $padR }}" y2="{{ round($y, 1) }}"
                      stroke="{{ $step === 0 ? '#64748B' : '#CBD5E1' }}" stroke-width="0.8" />
                <text x="{{ $padL - 6 }}" y="{{ round($y + 3, 1) }}" text-anchor="end" font-size="8.5" fill="#475569">{{ $shortVal }}</text>
            @endfor

            @foreach($rows as $idx => $row)
                @php
                    $cx = $padL + ($idx * $slotW) + ($slotW / 2);
                    $hPrim = ($row['omzet'] / $maxVal) * $plotH;
                    $hComp = ($row['compare_omzet'] / $maxVal) * $plotH;
                    $yPrim = $padT + $plotH - $hPrim;
                    $yComp = $padT + $plotH - $hComp;
                @endphp
                @if($hComp > 0)
                    <rect x="{{ round($cx - $barW - 1, 1) }}" y="{{ round($yComp, 1) }}" width="{{ round($barW, 1) }}" height="{{ max(1.5, round($hComp, 1)) }}" fill="#F59E0B" />
                @endif
                @if($hPrim > 0)
                    <rect x="{{ round($cx + 1, 1) }}" y="{{ round($yPrim, 1) }}" width="{{ round($barW, 1) }}" height="{{ max(1.5, round($hPrim, 1)) }}" fill="#16A34A" />
                @endif
                <text x="{{ round($cx, 1) }}" y="{{ $padT + $plotH + 12 }}" text-anchor="middle" font-size="8" font-weight="600" fill="#1E293B">{{ $row['axis_label'] }}</text>
            @endforeach
        </svg>
    </div>

    <!-- Tabel Lengkap Rincian Statistik -->
    <table class="w-full border-collapse text-[9.5px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-left">{{ ($summary['periode'] ?? 'bulanan') === 'bulanan' ? 'Tanggal' : 'Bulan' }}</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-center w-10">Nota</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right w-12">Qty</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right">Tunai</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right">Non-Tunai</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right">Agrinas / UMKM</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right">Omzet Utama</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right">Pembanding</th>
                <th class="border border-slate-300 px-1.5 py-1.5 text-right w-14">Growth</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $idx => $r)
                <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1 font-bold">{{ $r['full_label'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-center">{{ $r['transaksi_count'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right">{{ $r['qty_fmt'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right">{{ $r['tunai_rp'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right">{{ $r['non_tunai_rp'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right">{{ $r['agrinas_rp'] }} / {{ $r['umkm_rp'] }}</td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right font-bold whitespace-nowrap">
                        <span>{{ $r['omzet_rp'] }}</span>
                        @if(($r['omzet_dod_pct'] ?? null) !== null)
                            @php $gpPrint = (float) $r['omzet_dod_pct']; @endphp
                            <span class="ml-0.5 text-[8.5px] font-bold {{ $gpPrint > 0 ? 'text-emerald-700' : ($gpPrint < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                ({{ $gpPrint > 0 ? '+' : '' }}{{ number_format($gpPrint, 2, ',', '.') }}%)
                            </span>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right whitespace-nowrap">
                        <span>{{ $r['compare_omzet_rp'] }}</span>
                        @if(($r['compare_dod_pct'] ?? null) !== null)
                            @php $gpCompPrint = (float) $r['compare_dod_pct']; @endphp
                            <span class="ml-0.5 text-[8.5px] font-bold {{ $gpCompPrint > 0 ? 'text-emerald-700' : ($gpCompPrint < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                ({{ $gpCompPrint > 0 ? '+' : '' }}{{ number_format($gpCompPrint, 2, ',', '.') }}%)
                            </span>
                        @endif
                    </td>
                    <td class="border border-slate-300 px-1.5 py-1 text-right font-semibold {{ ($r['growth_pct'] ?? 0) > 0 ? 'text-emerald-700' : (($r['growth_pct'] ?? 0) < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                        {{ $r['growth_pct'] === null ? '-' : (($r['growth_pct'] > 0 ? '+' : '').number_format((float) $r['growth_pct'], 2, ',', '.').'%') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-6 grid grid-cols-2 gap-8 text-[11px] text-center">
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
