@extends('layouts.app')
@section('title', 'Log Aktivitas & Audit Sesi User')
@section('page_title', 'Log Aktivitas & Audit Sesi User')

@section('content')
<div data-kdkmp-ajax-root data-kdkmp-partial-zone="log-aktivitas" class="space-y-6">
    {{-- Header Banner --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold mb-2">
                <i class="fa-solid fa-shield-halved"></i>
                Eksklusif Manajer • Audit Keamanan & Jaringan
            </div>
            <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">Log Aktivitas, Status Online & Audit Provider (ISP)</h2>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Memantau status online akun pegawai, riwayat login/logout, log aktivitas operasional (Penjualan POS, STB Masuk, Shift, Presensi, Master, Buku Tamu, Kalender), alamat IP, serta nama provider internet.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <form method="POST" action="{{ route('log-aktivitas.sync', request()->only(['scope', 'user_id', 'module', 'action', 'start_date', 'end_date', 'q'])) }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs sm:text-sm font-bold border border-slate-200 transition cursor-pointer">
                    <i class="fa-solid fa-rotate"></i>
                    <span>Sinkronisasi Log Historis</span>
                </button>
            </form>
            <a href="{{ route('log-aktivitas.pdf', request()->query()) }}"
               data-kdkmp-ajax-export-link
               data-base-url="{{ route('log-aktivitas.pdf') }}"
               target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs sm:text-sm font-bold shadow-sm transition">
                <i class="fa-solid fa-print"></i>
                <span>Preview &amp; Cetak A4 (PDF)</span>
            </a>
        </div>
    </div>

    {{-- Ringkasan Status Akun Semua User --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-users-viewfinder text-emerald-600"></i>
                    Status Sesi & Last Online Semua Akun ({{ $users->count() }} Akun)
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Status <span class="font-semibold text-emerald-600">Online Sekarang</span> aktif jika terdapat aktivitas dalam 5 menit terakhir.
                </p>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-700">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                <span>{{ $onlineCount }} Online Sekarang</span>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
            @foreach($users as $account)
                @php
                    $isOnline = $account->last_seen_at && $account->last_seen_at->gte($onlineCutoff);
                @endphp
                <div class="rounded-xl border {{ $isOnline ? 'border-emerald-300 bg-emerald-50/40' : 'border-slate-200 bg-slate-50/60' }} p-3.5 transition">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-900 truncate">{{ $account->name }}</p>
                            <p class="text-[11px] text-slate-500 truncate">{{ $account->role_jabatan ?? '-' }} • {{ '@' . $account->username }}</p>
                        </div>
                        @if($isOnline)
                            <span class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                Online Sekarang
                            </span>
                        @else
                            <span class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-200 text-slate-600 text-[11px] font-semibold">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                Offline
                            </span>
                        @endif
                    </div>

                    <div class="mt-3 space-y-1.5 text-[11px] text-slate-600 border-t border-slate-200/70 pt-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400">Last Online:</span>
                            <span class="font-semibold text-slate-800 text-right">
                                {{ $account->last_seen_at ? $account->last_seen_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB (' . $account->last_seen_at->diffForHumans() . ')' : 'Belum tercatat' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400">Last Login:</span>
                            <span class="font-medium text-slate-700 text-right">
                                {{ $account->last_login_at ? $account->last_login_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '-' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400">Last Logout:</span>
                            <span class="font-medium text-slate-700 text-right">
                                {{ $account->last_logout_at ? $account->last_logout_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '-' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400">IP Terakhir:</span>
                            <span class="font-mono text-[11px] font-semibold text-slate-800">{{ $account->last_ip ?: '-' }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-slate-400 shrink-0">Provider / ISP:</span>
                            <span class="font-semibold text-sky-700 text-right break-words">{{ $account->last_isp ?: '-' }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-slate-400 shrink-0">Perangkat:</span>
                            <span class="text-slate-700 text-right break-words">{{ $account->last_device ?: '-' }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Filter & Tabel Riwayat Aktivitas Detail --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-4">
            <div>
                <h3 class="text-sm sm:text-base font-extrabold text-slate-900">Riwayat Login &amp; Log Aktivitas Detail</h3>
                <p class="text-xs text-slate-500">Menampilkan {{ $logs->total() }} catatan aktivitas (WIB).</p>
            </div>

            {{-- Tab Pemisah Riwayat Login vs Log Operasional --}}
            <div class="inline-flex flex-wrap gap-1.5 bg-slate-100 p-1 rounded-xl border border-slate-200">
                @php
                    $scopeTabs = [
                        'all' => ['label' => 'Semua Log', 'count' => $counts['all']],
                        'auth' => ['label' => 'Riwayat Login / Logout', 'count' => $counts['auth']],
                        'operasional' => ['label' => 'Riwayat Operasional & Modul', 'count' => $counts['operasional']],
                    ];
                @endphp
                @foreach($scopeTabs as $scopeKey => $tabInfo)
                    @php
                        $isActiveScope = ($filters['scope'] ?? 'all') === $scopeKey;
                        $tabUrl = route('log-aktivitas.index', array_merge(request()->except(['page', 'scope']), ['scope' => $scopeKey]));
                    @endphp
                    <a href="{{ $tabUrl }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition {{ $isActiveScope ? 'bg-[#134E5E] text-white shadow-sm' : 'text-slate-600 hover:bg-white hover:text-slate-900' }}">
                        <span>{{ $tabInfo['label'] }}</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $isActiveScope ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">
                            {{ $tabInfo['count'] }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        <form method="GET" action="{{ route('log-aktivitas.index') }}" data-kdkmp-ajax-filter class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 mb-5 bg-slate-50/80 p-3.5 rounded-2xl border border-slate-200 items-end">
            <input type="hidden" name="scope" value="{{ $filters['scope'] ?? 'all' }}">
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">User</label>
                <select name="user_id" class="w-full rounded-xl border border-slate-300 bg-white text-xs px-3 py-2">
                    <option value="">Semua User</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" @selected((string) $u->id === $filters['user_id'])>{{ $u->name }} ({{ $u->role_jabatan }})</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Modul</label>
                <select name="module" class="w-full rounded-xl border border-slate-300 bg-white text-xs px-3 py-2">
                    <option value="">Semua Modul</option>
                    @foreach($modules as $mod)
                        <option value="{{ $mod }}" @selected($mod === $filters['module'])>{{ $mod }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Aksi</label>
                <select name="action" class="w-full rounded-xl border border-slate-300 bg-white text-xs px-3 py-2">
                    <option value="">Semua Aksi</option>
                    @foreach($actions as $act)
                        <option value="{{ $act }}" @selected($act === $filters['action'])>{{ $act }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-3 min-w-0">
                <x-daterangepicker
                    :start-date="$filters['start_date']"
                    :end-date="$filters['end_date']"
                    :allow-empty="true"
                    :ajax="true"
                    :compact="true"
                    label="Rentang Tanggal"
                />
            </div>
            <div class="lg:col-span-3 min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari IP / Provider / Ket.</label>
                <div class="flex gap-1.5 min-w-0">
                    <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="INV-, STB-, Telkomsel..."
                           class="flex-1 min-w-0 rounded-xl border border-slate-300 bg-white text-xs px-3 py-2">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shrink-0 cursor-pointer" title="Cari">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <a href="{{ route('log-aktivitas.index', ['scope' => $filters['scope'] ?? 'all']) }}" data-kdkmp-ajax-reset data-reset-start="" data-reset-end=""
                       class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold shrink-0 inline-flex items-center" title="Reset Filter">
                        Reset
                    </a>
                </div>
            </div>
        </form>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-kdkmp-ajax-swap="table" class="transition-opacity duration-150">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">Waktu (WIB)</th>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">User &amp; Role</th>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">Modul &amp; Aksi</th>
                        <th class="px-3.5 py-3 text-left">Keterangan</th>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">Alamat IP &amp; Provider (ISP)</th>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">Perangkat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($logs as $log)
                        @php
                            $connType = $log->connection_type ?: 'Lokal';
                            $connBadgeClass = match($connType) {
                                'Seluler' => 'bg-amber-100 text-amber-800 border-amber-200',
                                'Broadband Wi-Fi' => 'bg-sky-100 text-sky-800 border-sky-200',
                                'Sistem' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                            $connBadgeLabel = $connType === 'Broadband Wi-Fi' ? 'Wi-Fi/Broadband' : $connType;
                            $actionBadgeClass = match($log->action) {
                                'LOGIN', 'LOGOUT' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
                                'TRANSAKSI_POS', 'OPEN_SHIFT', 'CLOSE_SHIFT' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                'INPUT_STB' => 'bg-sky-50 text-sky-800 border-sky-200',
                                'VOID_POS', 'AUDIT_SENSITIF' => 'bg-rose-50 text-rose-800 border-rose-200',
                                default => 'bg-slate-100 text-slate-800 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-3.5 py-3 whitespace-nowrap text-slate-700 font-medium">
                                {{ $log->created_at ? $log->created_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '-' }}
                            </td>
                            <td class="px-3.5 py-3 whitespace-nowrap">
                                <div class="font-bold text-slate-900">{{ $log->user?->name ?? 'Sistem / Tamu' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $log->user?->role_jabatan ?? '-' }}</div>
                            </td>
                            <td class="px-3.5 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md border font-bold text-[10px] {{ $actionBadgeClass }}">
                                    {{ $log->action }}
                                </span>
                                <div class="text-[11px] text-slate-500 mt-1">{{ $log->module }}</div>
                            </td>
                            <td class="px-3.5 py-3 text-slate-700 max-w-xs break-words">
                                {{ $log->description }}
                            </td>
                            <td class="px-3.5 py-3 whitespace-nowrap">
                                <div class="font-mono text-[11px] font-bold text-slate-800">{{ $log->ip_address ?: '-' }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $connBadgeClass }}">
                                        {{ $connBadgeLabel }}
                                    </span>
                                    <span class="text-[11px] text-slate-600 font-medium">{{ $log->isp_name ?: '-' }}</span>
                                </div>
                            </td>
                            <td class="px-3.5 py-3 text-slate-600 max-w-[200px] break-words">
                                {{ $log->device_info ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                Belum ada catatan aktivitas yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
                </div>

                @if($logs->hasPages())
                    <div class="mt-4">
                        {{ $logs->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
