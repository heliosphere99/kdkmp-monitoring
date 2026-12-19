@extends('layouts.app')

@section('title', 'Analisis Konten TikTok')

@section('content')
@php
    $canCreate = kdkmp_can('analisis_tiktok', 'can_create');
    $canEdit = kdkmp_can('analisis_tiktok', 'can_edit');
    $canDelete = kdkmp_can('analisis_tiktok', 'can_delete');
    $canExport = kdkmp_can('analisis_tiktok', 'can_export');
    $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
    $latestSyncFormatted = $latestSyncAt
        ? \Carbon\Carbon::parse($latestSyncAt)->timezone($tz)->format('d/m/Y H:i').' WIB'
        : 'Belum pernah disinkronkan';
@endphp

<div
    data-kdkmp-ajax-root
    data-kdkmp-partial-zone="tiktok-index"
    x-data="tiktokAnalyticsManager({
        refreshTargets: @js($refreshTargets),
        showManualOnError: @js((bool) session('open_manual_tiktok')),
        oldUrl: @js(old('tiktok_url', '')),
    })"
    class="space-y-5"
>
    <!-- 1. Kartu Profil Akun TikTok & Tombol Besar Refresh Semua Statistik -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                @if($profileSource?->author_avatar)
                    <img src="{{ $profileSource->author_avatar }}" alt="{{ $profileSource->author_nickname }}"
                         class="w-16 h-16 rounded-2xl object-cover border-2 border-[#134E5E]/20 flex-shrink-0 bg-slate-100">
                @else
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-[#134E5E] to-[#16A34A] text-white flex items-center justify-center text-2xl font-black flex-shrink-0">
                        ♪
                    </div>
                @endif
                <div class="min-w-0">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-[#134E5E] text-[10px] font-bold mb-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#16A34A]"></span>
                        Analisis Konten TikTok (TikWM API)
                    </div>
                    <h1 class="text-lg sm:text-xl font-extrabold text-[#134E5E] truncate">
                        {{ $profileSource?->author_nickname ?: 'Akun TikTok Gerai KDKMP' }}
                    </h1>
                    <div class="flex flex-wrap items-center gap-2.5 text-xs text-slate-500 mt-0.5">
                        @if($profileSource?->author_unique_id)
                            <span class="font-bold text-slate-700">{{ '@'.ltrim($profileSource->author_unique_id, '@') }}</span>
                            @if($profileSource->author_profile_url)
                                <a href="{{ $profileSource->author_profile_url }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] transition">
                                    Buka Profil TikTok ↗
                                </a>
                            @endif
                        @else
                            <span>Tambahkan tautan video TikTok pertama untuk memuat profil akun.</span>
                        @endif
                    </div>
                    <div class="text-[11px] text-slate-400 mt-1">
                        Sinkronisasi terakhir: <strong class="text-slate-600">{{ $latestSyncFormatted }}</strong>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                @if($canEdit)
                    <button
                        type="button"
                        @click="runBatchRefresh()"
                        :disabled="refreshing || refreshTargets.length === 0"
                        class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-2xl bg-gradient-to-r from-[#134E5E] to-[#16A34A] hover:opacity-95 disabled:opacity-50 text-white text-sm font-extrabold shadow-md transition cursor-pointer"
                    >
                        <span :class="{ 'animate-spin inline-block': refreshing }">↻</span>
                        <span x-text="refreshing ? 'Menyinkronkan...' : 'Refresh Semua Statistik (' + refreshTargets.length + ')'"></span>
                    </button>
                @endif
                @if($canExport)
                    <div class="flex items-center gap-2">
                        <a href="{{ route('analisis-tiktok.print', request()->except(['page', 'per_page'])) }}" target="_blank"
                           class="px-3.5 py-3 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition">
                            🖨 Cetak A4
                        </a>
                        <a href="{{ route('analisis-tiktok.excel', request()->except(['page', 'per_page'])) }}"
                           class="px-3.5 py-3 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                            📊 Excel
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- Progress Bar Batch Refresh (Aman Timeout cPanel) -->
        <div x-show="refreshing || refreshSummary" x-cloak class="rounded-xl border border-[#134E5E]/20 bg-[#134E5E]/[0.04] p-3 space-y-1.5">
            <div class="flex items-center justify-between text-xs font-bold text-[#134E5E]">
                <span x-text="refreshStatusText"></span>
                <span x-text="refreshDone + ' / ' + refreshTargets.length"></span>
            </div>
            <div class="h-2 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full bg-[#16A34A] transition-all duration-200"
                     :style="'width:' + (refreshTargets.length ? Math.round((refreshDone / refreshTargets.length) * 100) : 0) + '%'"></div>
            </div>
        </div>

        <!-- 6 Kartu Ringkasan KPI -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 pt-1">
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                <div class="text-[10px] font-bold uppercase text-slate-500">Total Konten</div>
                <div class="text-lg font-extrabold text-slate-800 mt-0.5">{{ number_format($kpi['total_contents']) }}</div>
            </div>
            <div class="p-3.5 rounded-xl bg-sky-50 border border-sky-200">
                <div class="text-[10px] font-bold uppercase text-sky-700">Total Views</div>
                <div class="text-lg font-extrabold text-sky-800 mt-0.5">{{ number_format($kpi['total_views']) }}</div>
            </div>
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                <div class="text-[10px] font-bold uppercase text-rose-700">Total Likes</div>
                <div class="text-lg font-extrabold text-rose-700 mt-0.5">{{ number_format($kpi['total_likes']) }}</div>
            </div>
            <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-200">
                <div class="text-[10px] font-bold uppercase text-indigo-700">Komentar &amp; Share</div>
                <div class="text-lg font-extrabold text-indigo-800 mt-0.5">{{ number_format($kpi['total_comments_shares']) }}</div>
                <div class="text-[10px] text-indigo-600">{{ number_format($kpi['total_comments']) }} km &bull; {{ number_format($kpi['total_shares']) }} shr</div>
            </div>
            <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200">
                <div class="text-[10px] font-bold uppercase text-amber-800">Total Simpan (Saves)</div>
                <div class="text-lg font-extrabold text-amber-800 mt-0.5">{{ number_format($kpi['total_saves']) }}</div>
            </div>
            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-col justify-between gap-1">
                <div>
                    <div class="text-[10px] font-bold uppercase text-emerald-700">Rata-rata Engagement</div>
                    <div class="text-lg font-extrabold text-[#16A34A] mt-0.5">{{ number_format($kpi['avg_engagement'], 2, ',', '.') }}%</div>
                </div>
                <button type="button" @click="erGuideOpen = true"
                        class="text-left text-[10px] font-bold text-[#134E5E] hover:underline inline-flex items-center gap-1 cursor-pointer">
                    <span>ℹ️ Cara Hitung &amp; Kategori ER</span>
                </button>
            </div>
        </div>
    </div>

    <!-- 2. Form Ambil Data Konten Baru (TikWM API + Fallback Manual) -->
    @if($canCreate)
        <form action="{{ route('analisis-tiktok.store') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E]">+ Tambah / Sinkronkan Konten TikTok</h2>
                    <p class="text-[11px] text-slate-500">Tempel tautan video TikTok (<code>tiktok.com/@.../video/...</code> atau <code>vt.tiktok.com/...</code>) lalu pilih tag kategori.</p>
                </div>
                <button type="button" @click="openManualModal()"
                    class="px-3 py-1.5 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-bold transition">
                    ✎ Fallback Input Manual
                </button>
            </div>

            <div class="grid lg:grid-cols-12 gap-3 items-start">
                <div class="lg:col-span-6 space-y-2">
                    <label class="block text-[11px] font-bold text-slate-600">URL Video TikTok <span class="text-rose-500">*</span></label>
                    <div class="flex gap-2">
                        <input type="url" name="tiktok_url" value="{{ old('tiktok_url') }}" required
                               placeholder="https://www.tiktok.com/@akun/video/7456... atau https://vt.tiktok.com/..."
                               class="flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-xs focus:border-[#134E5E]">
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-xs font-bold whitespace-nowrap shadow-xs">
                            ⚡ Tarik Data API
                        </button>
                    </div>
                    @if(session('open_manual_tiktok'))
                        <div class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                            <span>API TikWM sedang gagal/timeout? Gunakan input manual untuk URL ini.</span>
                            <button type="button" @click="openManualModal(oldUrl)" class="font-extrabold underline flex-shrink-0">Buka Input Manual</button>
                        </div>
                    @endif
                </div>

                <div class="lg:col-span-6 space-y-2">
                    <label class="block text-[11px] font-bold text-slate-600">Pilih Tag Kategori Konten</label>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach(\App\Models\TiktokContent::DEFAULT_TAGS as $tag)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-slate-200 bg-slate-50 hover:bg-emerald-50 text-[11px] font-semibold text-slate-700 cursor-pointer">
                                <input type="checkbox" name="tags[]" value="{{ $tag }}"
                                       @checked(in_array($tag, (array) old('tags', []), true))
                                       class="rounded text-[#16A34A]">
                                <span>{{ $tag }}</span>
                            </label>
                        @endforeach
                    </div>
                    <input type="text" name="custom_tags" value="{{ old('custom_tags') }}"
                           placeholder="Tag kustom tambahan (opsional, pisahkan dengan koma: Lebaran, Diskon)"
                           class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs focus:border-[#134E5E]">
                </div>
            </div>
        </form>
    @endif

    <!-- 3. Panel Filter & Pencarian (Standard DateRangePicker + 12-col Fix + AJAX) -->
    <form method="GET" action="{{ route('analisis-tiktok.index') }}" data-kdkmp-ajax-filter class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs space-y-3">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-3 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Judul / Caption / Akun</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Cari caption, ID video, musik..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
            </div>
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tag Kategori</label>
                <select name="tag" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                    <option value="">Semua Tag</option>
                    @foreach($availableTags as $tg)
                        <option value="{{ $tg }}" @selected($filters['tag'] === $tg)>{{ $tg }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Performa ER</label>
                <select name="er_category" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                    <option value="">Semua Performa</option>
                    <option value="sangat_viral" @selected($filters['er_category'] === 'sangat_viral')>Sangat Viral (≥ 10%)</option>
                    <option value="tinggi" @selected($filters['er_category'] === 'tinggi')>Tinggi (5% – 9,99%)</option>
                    <option value="cukup" @selected($filters['er_category'] === 'cukup')>Cukup (2% – 4,99%)</option>
                    <option value="rendah" @selected($filters['er_category'] === 'rendah')>Rendah (&lt; 2%)</option>
                </select>
            </div>
            <div class="lg:col-span-3 min-w-0">
                <x-daterangepicker
                    :start-date="$filters['start_date']"
                    :end-date="$filters['end_date']"
                    :allow-empty="true"
                    :ajax="true"
                    :compact="true"
                    label="Rentang Tanggal Upload"
                />
            </div>
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Urutkan</label>
                <div class="flex items-center gap-1.5 min-w-0">
                    <select name="sort" class="flex-1 min-w-0 rounded-xl border border-slate-300 px-2.5 py-2 text-xs bg-white">
                        <option value="terbaru" @selected($filters['sort'] === 'terbaru')>Terbaru</option>
                        <option value="views" @selected($filters['sort'] === 'views')>Views</option>
                        <option value="likes" @selected($filters['sort'] === 'likes')>Likes</option>
                        <option value="saves" @selected($filters['sort'] === 'saves')>Saves</option>
                        <option value="engagement" @selected($filters['sort'] === 'engagement')>ER %</option>
                    </select>
                    <a href="{{ route('analisis-tiktok.index') }}" data-kdkmp-ajax-reset data-reset-start="" data-reset-end=""
                       class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-600 text-xs font-bold hover:bg-slate-50 shrink-0" title="Reset Filter">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <!-- 4. Tabel Daftar Konten Teranalisis (AJAX Swap Area) -->
    <div class="relative bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center bg-white/60 backdrop-blur-[1px]">
            <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                Memuat data...
            </div>
        </div>
        <div data-kdkmp-ajax-swap="table" class="transition-opacity duration-150">
            <div class="overflow-x-auto">
                <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-10">No</th>
                        <th class="px-3 py-3 text-left min-w-[260px]">Thumbnail &amp; Judul / Caption</th>
                        <th class="px-3 py-3 text-left">Tag Kategori</th>
                        <th class="px-3 py-3 text-center">Tgl Upload (WIB) &amp; Durasi</th>
                        <th class="px-3 py-3 text-right">Views</th>
                        <th class="px-3 py-3 text-right">Likes</th>
                        <th class="px-3 py-3 text-right">Komentar</th>
                        <th class="px-3 py-3 text-right">Share</th>
                        <th class="px-3 py-3 text-right">Simpan</th>
                        <th class="px-3 py-3 text-right">Engagement</th>
                        <th class="px-3 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($contents as $idx => $item)
                        @php
                            $rowNo = ($contents->firstItem() ?? 1) + $idx;
                            $viewsDelta = $item->metricDelta('play_count');
                            $erCategory = $item->engagement_category;
                            $uploadWib = $item->published_at
                                ? $item->published_at->copy()->timezone($tz)->format('d/m/Y H:i').' WIB'
                                : '-';
                            $detailPayload = [
                                'video_id' => $item->video_id,
                                'tiktok_url' => $item->tiktok_url,
                                'stream_url' => route('tiktok.stream', $item),
                                'title' => $item->title ?: '-',
                                'cover_url' => $item->cover_url,
                                'duration_formatted' => $item->duration_formatted,
                                'upload_wib' => $uploadWib,
                                'author_nickname' => $item->author_nickname ?: '-',
                                'author_handle' => $item->author_unique_id ? '@'.ltrim($item->author_unique_id, '@') : '-',
                                'author_avatar' => $item->author_avatar,
                                'author_profile_url' => $item->author_profile_url,
                                'music_title' => $item->music_title ?: '-',
                                'music_author' => $item->music_author ?: '-',
                                'tags' => $item->tags ?? [],
                                'play_count' => $item->play_count,
                                'digg_count' => $item->digg_count,
                                'comment_count' => $item->comment_count,
                                'share_count' => $item->share_count,
                                'collect_count' => $item->collect_count,
                                'download_count' => $item->download_count,
                                'engagement_rate' => $item->engagement_rate,
                                'save_rate' => $item->save_rate,
                                'share_rate' => $item->share_rate,
                                'save_ratio' => $item->save_rate,
                                'er_category_label' => $erCategory['label'],
                                'er_category_badge' => $erCategory['badge_class'],
                                'er_category_desc' => $erCategory['description'],
                                'has_prev' => is_array($item->previous_metrics),
                                'delta_play' => $item->metricDelta('play_count'),
                                'delta_digg' => $item->metricDelta('digg_count'),
                                'delta_comment' => $item->metricDelta('comment_count'),
                                'delta_share' => $item->metricDelta('share_count'),
                                'delta_collect' => $item->metricDelta('collect_count'),
                                'delta_download' => $item->metricDelta('download_count'),
                                'last_synced' => $item->last_synced_at ? $item->last_synced_at->copy()->timezone($tz)->format('d/m/Y H:i').' WIB' : '-',
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 align-top">
                            <td class="px-3 py-3 text-center font-semibold text-slate-400">{{ $rowNo }}</td>
                            <td class="px-3 py-3">
                                <div class="flex items-start gap-2.5">
                                    @if($item->cover_url)
                                        <img src="{{ $item->cover_url }}" alt="Cover"
                                             class="w-12 h-16 rounded-lg object-cover border border-slate-200 flex-shrink-0 bg-slate-100">
                                    @else
                                        <div class="w-12 h-16 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 text-xs flex-shrink-0">♪</div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-800 line-clamp-2 leading-snug">{{ $item->title ?: 'Tanpa judul/caption' }}</div>
                                        <div class="text-[10px] text-slate-500 mt-1 font-mono">
                                            {{ $item->author_unique_id ? '@'.ltrim($item->author_unique_id, '@') : $item->video_id }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex flex-wrap gap-1 max-w-[170px]">
                                    @forelse(($item->tags ?? []) as $tg)
                                        <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ \App\Models\TiktokContent::tagBadgeClass($tg) }}">
                                            {{ $tg }}
                                        </span>
                                    @empty
                                        <span class="text-[11px] text-slate-400">-</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-3 py-3 text-center whitespace-nowrap">
                                <div class="font-semibold text-slate-700">{{ $uploadWib }}</div>
                                <span class="inline-block mt-1 px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                    ⏱ {{ $item->duration_formatted }}
                                </span>
                            </td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <div class="font-extrabold text-slate-800">{{ number_format($item->play_count) }}</div>
                                @if($viewsDelta > 0)
                                    <span class="inline-block text-[10px] font-bold text-emerald-600">+{{ number_format($viewsDelta) }}</span>
                                @elseif($viewsDelta < 0)
                                    <span class="inline-block text-[10px] font-bold text-rose-600">{{ number_format($viewsDelta) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-right font-bold text-rose-700 whitespace-nowrap">{{ number_format($item->digg_count) }}</td>
                            <td class="px-3 py-3 text-right font-semibold text-slate-700 whitespace-nowrap">{{ number_format($item->comment_count) }}</td>
                            <td class="px-3 py-3 text-right font-semibold text-indigo-700 whitespace-nowrap">{{ number_format($item->share_count) }}</td>
                            <td class="px-3 py-3 text-right font-bold text-amber-700 whitespace-nowrap">{{ number_format($item->collect_count) }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <div class="font-extrabold text-slate-900">{{ number_format($item->engagement_rate, 2, ',', '.') }}%</div>
                                <span class="inline-block mt-1 px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $erCategory['badge_class'] }}">
                                    {{ $erCategory['label'] }}
                                </span>
                            </td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" @click="openDetail(@js($detailPayload))"
                                        title="Detail Analisis" aria-label="Detail Analisis"
                                        class="w-8 h-8 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E]/20 text-[#134E5E] inline-flex items-center justify-center transition cursor-pointer">
                                        <x-action-icon name="detail" />
                                    </button>
                                    <button type="button" @click="openPlayer(@js($detailPayload))"
                                        title="Putar Video Konten" aria-label="Putar Video Konten"
                                        class="w-8 h-8 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 inline-flex items-center justify-center transition cursor-pointer">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z"/>
                                        </svg>
                                    </button>
                                    @if($canDelete)
                                        <form action="{{ route('analisis-tiktok.destroy', $item) }}" method="POST" class="inline"
                                              data-kdkmp-ajax-delete-confirm="Hapus data analisis konten TikTok ID {{ $item->video_id }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Hapus Konten" aria-label="Hapus Konten"
                                                class="w-8 h-8 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 inline-flex items-center justify-center transition cursor-pointer">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-4 py-10 text-center text-slate-400">
                                Belum ada konten TikTok yang dianalisis. Masukkan tautan video di formulir di atas untuk mulai menganalisis.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-100">
                {{ $contents->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Detail Lengkap Konten TikTok -->
    <div x-show="detailOpen" x-cloak x-transition.opacity @click.self="detailOpen = false" @keydown.escape.window="detailOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white w-full max-w-3xl rounded-2xl shadow-2xl border border-slate-200 max-h-[92vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Detail Analisis Konten TikTok</h3>
                    <p class="text-[11px] text-slate-500 font-mono" x-text="'ID Video: ' + (detail.video_id || '-') + ' • Sync: ' + (detail.last_synced || '-')"></p>
                </div>
                <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div class="flex flex-col sm:flex-row gap-4">
                    <div class="sm:w-44 flex-shrink-0">
                        <template x-if="detail.cover_url">
                            <img :src="detail.cover_url" alt="Cover" class="w-full aspect-[9/14] object-cover rounded-xl border border-slate-200 bg-slate-100">
                        </template>
                        <template x-if="!detail.cover_url">
                            <div class="w-full aspect-[9/14] rounded-xl border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-3xl text-slate-400">♪</div>
                        </template>
                    </div>
                    <div class="flex-1 space-y-3 min-w-0">
                        <div class="flex items-center gap-2.5">
                            <template x-if="detail.author_avatar">
                                <img :src="detail.author_avatar" class="w-9 h-9 rounded-full object-cover border border-slate-200">
                            </template>
                            <div>
                                <div class="font-extrabold text-slate-800" x-text="detail.author_nickname"></div>
                                <div class="text-[11px] text-slate-500" x-text="detail.author_handle"></div>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 leading-relaxed whitespace-pre-line" x-text="detail.title"></div>

                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-slate-400 block">Tanggal Upload</span>
                                <strong class="text-slate-800" x-text="detail.upload_wib + ' (' + detail.duration_formatted + ')'"></strong>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-slate-400 block">Musik Latar</span>
                                <strong class="text-slate-800 truncate block" x-text="detail.music_title + ' — ' + detail.music_author"></strong>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-1.5" x-show="(detail.tags || []).length > 0">
                            <template x-for="tg in (detail.tags || [])" :key="tg">
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]" x-text="tg"></span>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Grid Statistik Lengkap & Perbandingan -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-2 border-t border-slate-100">
                    <div class="p-3 rounded-xl bg-sky-50 border border-sky-200">
                        <div class="text-[10px] font-bold text-sky-700">Views</div>
                        <div class="text-base font-extrabold text-sky-900" x-text="fmtNum(detail.play_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_play)" x-text="fmtDelta(detail.delta_play)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200">
                        <div class="text-[10px] font-bold text-rose-700">Likes</div>
                        <div class="text-base font-extrabold text-rose-800" x-text="fmtNum(detail.digg_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_digg)" x-text="fmtDelta(detail.delta_digg)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold text-slate-600">Komentar</div>
                        <div class="text-base font-extrabold text-slate-800" x-text="fmtNum(detail.comment_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_comment)" x-text="fmtDelta(detail.delta_comment)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-200">
                        <div class="text-[10px] font-bold text-indigo-700">Share</div>
                        <div class="text-base font-extrabold text-indigo-900" x-text="fmtNum(detail.share_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_share)" x-text="fmtDelta(detail.delta_share)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200">
                        <div class="text-[10px] font-bold text-amber-800">Simpan (Saves)</div>
                        <div class="text-base font-extrabold text-amber-900" x-text="fmtNum(detail.collect_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_collect)" x-text="fmtDelta(detail.delta_collect)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold text-slate-600">Downloads</div>
                        <div class="text-base font-extrabold text-slate-800" x-text="fmtNum(detail.download_count)"></div>
                        <div x-show="detail.has_prev" class="text-[10px] font-bold" :class="deltaClass(detail.delta_download)" x-text="fmtDelta(detail.delta_download)"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                        <div class="text-[10px] font-bold text-emerald-700">Engagement Rate</div>
                        <div class="text-base font-extrabold text-[#16A34A]" x-text="Number(detail.engagement_rate || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 }) + '%'"></div>
                        <span class="inline-block mt-1 px-2 py-0.5 rounded-full border text-[10px] font-bold"
                              :class="detail.er_category_badge"
                              x-text="detail.er_category_label || '-'"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                        <div class="text-[10px] font-bold text-emerald-700">Save Rate &amp; Share Rate</div>
                        <div class="text-xs font-extrabold text-[#134E5E] mt-0.5">
                            Save: <span x-text="Number(detail.save_rate || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 }) + '%'"></span>
                        </div>
                        <div class="text-xs font-extrabold text-indigo-700">
                            Share: <span x-text="Number(detail.share_rate || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 }) + '%'"></span>
                        </div>
                    </div>
                </div>

                <!-- Simulasi Perhitungan Angka Nyata Video Ini -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-extrabold text-[#134E5E]">🧮 Simulasi Perhitungan Engagement Rate Konten Ini</span>
                        <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold" :class="detail.er_category_badge" x-text="detail.er_category_label"></span>
                    </div>
                    <div class="text-[11px] font-mono text-slate-700 bg-white rounded-lg border border-slate-200 px-3 py-2 leading-relaxed">
                        ER = ((<span x-text="fmtNum(detail.digg_count)"></span> Likes + <span x-text="fmtNum(detail.comment_count)"></span> Komen + <span x-text="fmtNum(detail.share_count)"></span> Share + <span x-text="fmtNum(detail.collect_count)"></span> Simpan) / <span x-text="fmtNum(detail.play_count)"></span> Views) × 100%
                        <br>
                        &nbsp;&nbsp;&nbsp;= (<strong x-text="fmtNum(Number(detail.digg_count || 0) + Number(detail.comment_count || 0) + Number(detail.share_count || 0) + Number(detail.collect_count || 0))"></strong> / <strong x-text="fmtNum(detail.play_count)"></strong>) × 100%
                        = <strong class="text-[#16A34A]" x-text="Number(detail.engagement_rate || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 }) + '%'"></strong>
                    </div>
                    <div class="text-[11px] text-slate-600" x-text="detail.er_category_desc"></div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <a :href="detail.tiktok_url || '#'" target="_blank" rel="noopener noreferrer"
                       class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold text-xs">Buka Video di TikTok ↗</a>
                    <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 font-bold text-xs">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Panduan Rumus & 4 Kategori Performa ER -->
    <div x-show="erGuideOpen" x-cloak x-transition.opacity @click.self="erGuideOpen = false" @keydown.escape.window="erGuideOpen && (erGuideOpen = false)"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl border border-slate-200 max-h-[92vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Cara Hitung &amp; Kategori Performa Engagement Rate (ER)</h3>
                    <p class="text-[11px] text-slate-500">Panduan evaluasi kualitas interaksi warga terhadap konten TikTok Gerai KDKMP.</p>
                </div>
                <button type="button" @click="erGuideOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div class="p-4 rounded-xl bg-[#134E5E]/[0.04] border border-[#134E5E]/20 space-y-2">
                    <div class="font-extrabold text-[#134E5E]">📐 Rumus Perhitungan Metrik</div>
                    <div class="font-mono text-[11px] bg-white rounded-lg border border-slate-200 p-2.5 text-slate-800 space-y-1">
                        <div><strong>ER (%)</strong> = ((Likes + Komentar + Share + Simpan) / Views) × 100%</div>
                        <div><strong>Save Rate (%)</strong> = (Simpan / Views) × 100%</div>
                        <div><strong>Share Rate (%)</strong> = (Share / Views) × 100%</div>
                    </div>
                    <p class="text-[11px] text-slate-500">Jika <code>Views = 0</code>, seluruh rasio otomatis bernilai <code>0,00%</code> agar aman dari pembagian nol.</p>
                </div>

                <div>
                    <div class="font-extrabold text-slate-800 mb-2">📊 4 Kategori Performa Engagement Rate</div>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600 text-[11px] uppercase border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2 text-left">Rentang Skor ER</th>
                                    <th class="px-3 py-2 text-left">Kategori</th>
                                    <th class="px-3 py-2 text-left">Makna &amp; Rekomendasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach(array_reverse(\App\Models\TiktokContent::PERFORMANCE_CATEGORIES) as $cat)
                                    <tr>
                                        <td class="px-3 py-2.5 font-mono font-bold text-slate-800 whitespace-nowrap">{{ $cat['range'] }}</td>
                                        <td class="px-3 py-2.5 whitespace-nowrap">
                                            <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $cat['badge_class'] }}">
                                                {{ $cat['label'] }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 text-slate-600">{{ $cat['description'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <button type="button" @click="erGuideOpen = false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold text-xs">Mengerti</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Pemutar Video TikTok (HTML5 Video Proxy) -->
    <div x-show="playerOpen" x-cloak x-transition.opacity @click.self="closePlayer()" @keydown.escape.window="playerOpen && closePlayer()"
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/70 backdrop-blur-xs">
        <div class="bg-white w-full max-w-4xl rounded-2xl shadow-2xl border border-slate-200 max-h-[94vh] overflow-y-auto">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div class="min-w-0">
                    <h3 class="text-base font-extrabold text-[#134E5E] truncate">Pemutar Konten TikTok</h3>
                    <p class="text-[11px] text-slate-500 font-mono truncate" x-text="(playerItem.author_handle || '-') + ' • ID: ' + (playerItem.video_id || '-')"></p>
                </div>
                <button type="button" @click="closePlayer()" aria-label="Tutup Pemutar"
                    class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <div class="p-4 sm:p-5 flex flex-col md:flex-row gap-5 items-start">
                <!-- HTML5 <video> Proxy MP4 9:16 -->
                <div class="w-full md:w-[310px] flex-shrink-0 flex justify-center">
                    <div class="w-[304px] max-w-full aspect-[9/16] h-[540px] rounded-2xl overflow-hidden border border-slate-200 bg-slate-950 shadow-sm flex items-center justify-center relative">
                        <template x-if="playerOpen && playerSrc && !playerError">
                            <video
                                x-ref="videoPlayer"
                                :src="playerSrc"
                                :poster="playerItem.cover_url || ''"
                                controls
                                autoplay
                                playsinline
                                preload="metadata"
                                x-on:error="playerError = true"
                                class="w-full h-full object-contain bg-black"
                            >
                                Browser Anda tidak mendukung pemutar video HTML5.
                            </video>
                        </template>
                        <template x-if="!playerSrc || playerError">
                            <div class="p-5 text-center text-white/80 text-xs space-y-3">
                                <div class="text-2xl">♪</div>
                                <p x-text="playerError ? 'Video MP4 gagal dimuat melalui proxy server.' : 'URL stream video TikTok tidak tersedia.'"></p>
                                <a :href="playerItem.tiktok_url || '#'" target="_blank" rel="noopener noreferrer"
                                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] text-white font-bold">Buka di Tab Baru ↗</a>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Informasi Pendamping -->
                <div class="flex-1 w-full space-y-4 text-xs min-w-0">
                    <div class="flex items-center gap-2.5">
                        <template x-if="playerItem.author_avatar">
                            <img :src="playerItem.author_avatar" alt="Avatar" class="w-10 h-10 rounded-full object-cover border border-slate-200">
                        </template>
                        <div class="min-w-0">
                            <div class="font-extrabold text-slate-800 truncate" x-text="playerItem.author_nickname || '-'"></div>
                            <div class="text-[11px] text-slate-500" x-text="(playerItem.author_handle || '-') + ' • ' + (playerItem.upload_wib || '-')"></div>
                        </div>
                    </div>

                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Judul / Caption</div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 leading-relaxed whitespace-pre-line" x-text="playerItem.title || '-'"></div>
                    </div>

                    <div x-show="(playerItem.tags || []).length > 0">
                        <div class="text-[10px] font-bold uppercase text-slate-400 mb-1.5">Tag Kategori</div>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="tg in (playerItem.tags || [])" :key="'pl-' + tg">
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]" x-text="tg"></span>
                            </template>
                        </div>
                    </div>

                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400 mb-1.5">Statistik Ringkas</div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200">
                                <div class="text-[10px] font-bold text-sky-700">Views</div>
                                <div class="text-sm font-extrabold text-sky-900" x-text="fmtNum(playerItem.play_count)"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200">
                                <div class="text-[10px] font-bold text-rose-700">Likes</div>
                                <div class="text-sm font-extrabold text-rose-800" x-text="fmtNum(playerItem.digg_count)"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="text-[10px] font-bold text-slate-600">Comments</div>
                                <div class="text-sm font-extrabold text-slate-800" x-text="fmtNum(playerItem.comment_count)"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-indigo-50 border border-indigo-200">
                                <div class="text-[10px] font-bold text-indigo-700">Shares</div>
                                <div class="text-sm font-extrabold text-indigo-900" x-text="fmtNum(playerItem.share_count)"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200">
                                <div class="text-[10px] font-bold text-amber-800">Saves</div>
                                <div class="text-sm font-extrabold text-amber-900" x-text="fmtNum(playerItem.collect_count)"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200">
                                <div class="text-[10px] font-bold text-emerald-700">Engagement</div>
                                <div class="text-sm font-extrabold text-[#16A34A]" x-text="Number(playerItem.engagement_rate || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 }) + '%'"></div>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                        <a :href="playerItem.tiktok_url || '#'" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white font-bold text-xs transition">
                            <span>Buka di Tab Baru ↗</span>
                        </a>
                        <button type="button" @click="closePlayer()"
                            class="px-4 py-2 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-600 font-bold text-xs cursor-pointer">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Fallback Input Manual -->
    @if($canCreate)
        <div x-show="manualOpen" x-cloak x-transition.opacity @click.self="manualOpen = false" @keydown.escape.window="manualOpen = false"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl border border-slate-200 max-h-[92vh] overflow-y-auto">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                    <div>
                        <h3 class="text-base font-extrabold text-[#134E5E]">Input Manual Konten TikTok</h3>
                        <p class="text-[11px] text-slate-500">Gunakan form ini bila API TikWM sedang tidak merespons.</p>
                    </div>
                    <button type="button" @click="manualOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
                </div>

                <form action="{{ route('analisis-tiktok.store-manual') }}" method="POST" class="p-5 space-y-3 text-xs">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">URL Video TikTok <span class="text-rose-500">*</span></label>
                            <input type="url" name="tiktok_url" x-model="manualUrl" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Judul / Caption Video <span class="text-rose-500">*</span></label>
                            <textarea name="title" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Username (@handle)</label>
                            <input type="text" name="author_unique_id" placeholder="kdkmplawatan" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Nama Akun</label>
                            <input type="text" name="author_nickname" placeholder="KDKMP Desa Lawatan" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Upload</label>
                            <input type="datetime-local" name="published_at" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Durasi (detik)</label>
                            <input type="number" name="duration" min="0" value="30" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                        <div><label class="block text-[10px] font-bold mb-1">Views</label><input type="number" name="play_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                        <div><label class="block text-[10px] font-bold mb-1">Likes</label><input type="number" name="digg_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                        <div><label class="block text-[10px] font-bold mb-1">Komentar</label><input type="number" name="comment_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                        <div><label class="block text-[10px] font-bold mb-1">Share</label><input type="number" name="share_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                        <div><label class="block text-[10px] font-bold mb-1">Simpan</label><input type="number" name="collect_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                        <div><label class="block text-[10px] font-bold mb-1">Downloads</label><input type="number" name="download_count" min="0" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1.5"></div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Tag Kategori</label>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach(\App\Models\TiktokContent::DEFAULT_TAGS as $tag)
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-full border border-slate-200 bg-slate-50 text-[11px] font-semibold">
                                    <input type="checkbox" name="tags[]" value="{{ $tag }}" class="rounded text-[#16A34A]">
                                    <span>{{ $tag }}</span>
                                </label>
                            @endforeach
                        </div>
                        <input type="text" name="custom_tags" placeholder="Tag kustom tambahan (opsional, pisahkan koma)" class="w-full mt-2 rounded-xl border border-slate-300 px-3 py-1.5">
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" @click="manualOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-600">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold">Simpan Manual</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function tiktokAnalyticsManager(config) {
    return {
        refreshTargets: config.refreshTargets || [],
        oldUrl: config.oldUrl || '',
        refreshing: false,
        refreshDone: 0,
        refreshStatusText: '',
        refreshSummary: '',
        detailOpen: false,
        detail: {},
        erGuideOpen: false,
        playerOpen: false,
        playerItem: {},
        playerSrc: '',
        playerError: false,
        manualOpen: false,
        manualUrl: '',

        openDetail(payload) {
            this.detail = payload || {};
            this.detailOpen = true;
        },
        openPlayer(payload) {
            this.playerItem = payload || {};
            this.playerError = false;
            this.playerSrc = String(this.playerItem.stream_url || '');
            this.playerOpen = true;
        },
        closePlayer() {
            const video = this.$refs.videoPlayer;
            if (video && typeof video.pause === 'function') {
                video.pause();
                video.removeAttribute('src');
                if (typeof video.load === 'function') {
                    video.load();
                }
            }
            this.playerOpen = false;
            this.playerSrc = '';
            this.playerError = false;
            this.playerItem = {};
        },
        openManualModal(presetUrl = '') {
            this.manualUrl = presetUrl || this.oldUrl || '';
            this.manualOpen = true;
        },
        fmtNum(val) {
            return Number(val || 0).toLocaleString('id-ID');
        },
        fmtDelta(d) {
            const n = Number(d || 0);
            if (n === 0) return '• Tetap (0)';
            return (n > 0 ? '▲ +' : '▼ ') + n.toLocaleString('id-ID');
        },
        deltaClass(d) {
            const n = Number(d || 0);
            if (n > 0) return 'text-emerald-700';
            if (n < 0) return 'text-rose-600';
            return 'text-slate-400';
        },
        async runBatchRefresh() {
            if (this.refreshing || this.refreshTargets.length === 0) return;
            this.refreshing = true;
            this.refreshDone = 0;
            this.refreshSummary = '';
            let successCount = 0;
            let failCount = 0;
            const csrf = document.querySelector('meta[name=csrf-token]')?.content || '';

            for (const target of this.refreshTargets) {
                this.refreshStatusText = `Memperbarui "${target.title}"...`;
                try {
                    const res = await fetch(target.url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                    });
                    if (res.ok) {
                        successCount++;
                    } else {
                        failCount++;
                    }
                } catch (e) {
                    failCount++;
                }
                this.refreshDone++;
            }

            this.refreshing = false;
            this.refreshSummary = `Selesai: ${successCount} berhasil, ${failCount} gagal.`;
            this.refreshStatusText = this.refreshSummary;
            window.showToast && window.showToast(
                failCount === 0 ? 'success' : 'warning',
                `Sinkronisasi selesai (${successCount} berhasil${failCount ? ', ' + failCount + ' gagal' : ''}).`
            );
            setTimeout(() => window.location.reload(), 600);
        },
    };
}
</script>
@endpush
