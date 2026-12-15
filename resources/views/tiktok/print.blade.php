@extends('layouts.print-a4')

@section('title', 'Laporan Analisis Konten TikTok')
@section('back_url', route('analisis-tiktok.index', request()->except(['page', 'per_page'])))
@section('doc_heading', 'Cetak Laporan Analisis Konten TikTok (A4)')

@section('a4_content')
    @php $tz = kdkmp_setting('timezone', 'Asia/Jakarta'); @endphp
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        .tiktok-print-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 8.6px;
            line-height: 1.3;
        }
        .tiktok-print-table th,
        .tiktok-print-table td {
            border: 1px solid #94a3b8;
            padding: 4px 5px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .tiktok-print-table th {
            background-color: #134E5E !important;
            color: #ffffff !important;
            font-weight: 700;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .tiktok-stripe {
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
            LAPORAN ANALISIS PERFORMA KONTEN TIKTOK
        </div>
        <div class="text-[10px] text-slate-600 mt-1">
            @if(!empty($filters['tag'])) <strong>Tag:</strong> {{ $filters['tag'] }} &nbsp;|&nbsp; @endif
            @if(!empty($filters['er_category'])) <strong>Kategori ER:</strong> {{ \App\Models\TiktokContent::PERFORMANCE_CATEGORIES[$filters['er_category']]['label'] ?? $filters['er_category'] }} &nbsp;|&nbsp; @endif
            @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                <strong>Periode:</strong> {{ $filters['start_date'] ?: '...' }} s/d {{ $filters['end_date'] ?: '...' }} &nbsp;|&nbsp;
            @endif
            <strong>Dicetak:</strong> {{ $printedAt }} &nbsp;&bull;&nbsp; Total: <strong>{{ $kpi['total_contents'] }} konten</strong>
        </div>
    </div>

    <div class="grid grid-cols-5 gap-2 mb-3 text-[9.5px]">
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-500">Total Views</div>
            <div class="text-xs font-black text-[#134E5E]">{{ number_format($kpi['total_views']) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-500">Total Likes</div>
            <div class="text-xs font-black text-rose-700">{{ number_format($kpi['total_likes']) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-500">Komentar &amp; Share</div>
            <div class="text-xs font-black text-indigo-800">{{ number_format($kpi['total_comments_shares']) }}</div>
        </div>
        <div class="border border-slate-300 rounded p-2 bg-slate-50">
            <div class="text-slate-500">Total Saves</div>
            <div class="text-xs font-black text-amber-800">{{ number_format($kpi['total_saves']) }}</div>
        </div>
        <div class="border border-emerald-300 rounded p-2 bg-emerald-50/70">
            <div class="text-emerald-800">Avg. Engagement</div>
            <div class="text-xs font-black text-[#16A34A]">{{ number_format($kpi['avg_engagement'], 2, ',', '.') }}%</div>
        </div>
    </div>

    <table class="tiktok-print-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">No</th>
                <th style="width: 24%;">Judul / Caption &amp; Akun</th>
                <th style="width: 12%;">Tag Kategori</th>
                <th style="width: 11%; text-align: center;">Upload (WIB) / Durasi</th>
                <th style="width: 8%; text-align: right;">Views</th>
                <th style="width: 6%; text-align: right;">Likes</th>
                <th style="width: 6%; text-align: right;">Komen</th>
                <th style="width: 6%; text-align: right;">Share</th>
                <th style="width: 6%; text-align: right;">Simpan</th>
                <th style="width: 7%; text-align: right;">Skor ER (%)</th>
                <th style="width: 10%; text-align: center;">Kategori Performa</th>
            </tr>
        </thead>
        <tbody>
            @forelse($contents as $idx => $item)
                @php $cat = $item->engagement_category; @endphp
                <tr class="{{ $idx % 2 === 1 ? 'tiktok-stripe' : '' }}">
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td>
                        <div class="font-bold text-slate-900">{{ \Illuminate\Support\Str::limit($item->title ?: '-', 100) }}</div>
                        <div class="text-[7.5px] text-slate-500 font-mono">
                            {{ $item->author_unique_id ? '@'.ltrim($item->author_unique_id, '@') : $item->video_id }}
                        </div>
                    </td>
                    <td>{{ !empty($item->tags) ? implode(', ', $item->tags) : '-' }}</td>
                    <td style="text-align: center;">
                        {{ $item->published_at ? $item->published_at->copy()->timezone($tz)->format('d/m/Y H:i') : '-' }}<br>
                        <span class="font-mono text-[7.5px] text-slate-500">{{ $item->duration_formatted }}</span>
                    </td>
                    <td style="text-align: right; font-weight: 700;">{{ number_format($item->play_count) }}</td>
                    <td style="text-align: right;">{{ number_format($item->digg_count) }}</td>
                    <td style="text-align: right;">{{ number_format($item->comment_count) }}</td>
                    <td style="text-align: right;">{{ number_format($item->share_count) }}</td>
                    <td style="text-align: right;">{{ number_format($item->collect_count) }}</td>
                    <td style="text-align: right; font-weight: 700;">{{ number_format($item->engagement_rate, 2, ',', '.') }}%</td>
                    <td style="text-align: center; font-weight: 700;">{{ $cat['label'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" style="text-align: center; padding: 16px; color: #64748b;">
                        Tidak ada data konten TikTok pada filter ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-6 grid grid-cols-2 gap-8 text-[10.5px] text-center" style="break-inside: avoid; page-break-inside: avoid;">
        <div>
            <div class="text-slate-600">Petugas Publikasi / Admin Medsos,</div>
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
