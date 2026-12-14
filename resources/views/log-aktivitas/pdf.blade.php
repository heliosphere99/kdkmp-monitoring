@extends('layouts.print-a4')
@section('a4_landscape', '1')
@section('title', 'Laporan Log Aktivitas & Audit Sesi User')
@section('back_url', route('log-aktivitas.index', array_filter(request()->only(['scope', 'user_id', 'module', 'action', 'start_date', 'end_date', 'q']))))
@section('doc_heading', 'Cetak Laporan Audit Sesi & Log Aktivitas User (A4 Landscape)')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            LAPORAN AUDIT SESI &amp; LOG AKTIVITAS USER
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Dicetak: {{ $printedAt }} oleh <strong>{{ $printedBy }}</strong>
            @if(($filters['scope'] ?? 'all') === 'auth') &bull; Kategori: Riwayat Login / Logout
            @elseif(($filters['scope'] ?? 'all') === 'operasional') &bull; Kategori: Riwayat Operasional &amp; Modul
            @endif
            @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                &bull; Periode: {{ $filters['start_date'] ?: '...' }} s/d {{ $filters['end_date'] ?: '...' }}
            @endif
            @if(!empty($filters['module'])) &bull; Modul: {{ $filters['module'] }} @endif
            @if(!empty($filters['action'])) &bull; Aksi: {{ $filters['action'] }} @endif
            @if(!empty($filters['q'])) &bull; Kata Kunci: "{{ $filters['q'] }}" @endif
        </div>
    </div>

    {{-- 1. Ringkasan Status Akun & Sesi Terakhir --}}
    <div class="mb-5">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            1. Ringkasan Status Akun &amp; Sesi Terakhir ({{ $users->count() }} Akun)
        </div>
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Nama &amp; Jabatan</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-18">Status</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Last Online</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Last Login</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Last Logout</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">IP &amp; Provider (ISP)</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Perangkat</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $idx => $u)
                    @php
                        $isOnline = $u->last_seen_at && $u->last_seen_at->gte($onlineCutoff);
                        $printTz = $tz ?? 'Asia/Jakarta';
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 text-center align-top">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div class="font-bold text-slate-900">{{ $u->name }}</div>
                            <div class="text-[9px] text-slate-500">{{ $u->role_jabatan }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 text-center align-top">
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $isOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $isOnline ? 'ONLINE' : 'OFFLINE' }}
                            </span>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 align-top font-mono text-[9px]">{{ $u->last_seen_at ? $u->last_seen_at->copy()->setTimezone($printTz)->format('d/m/Y H:i') : '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top font-mono text-[9px]">{{ $u->last_login_at ? $u->last_login_at->copy()->setTimezone($printTz)->format('d/m/Y H:i') : '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top font-mono text-[9px]">{{ $u->last_logout_at ? $u->last_logout_at->copy()->setTimezone($printTz)->format('d/m/Y H:i') : '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div class="font-mono font-bold text-[9.5px]">{{ $u->last_ip ?: '-' }}</div>
                            <div class="text-[9px] text-sky-700">{{ $u->last_isp ?: '-' }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 align-top text-[9px]">{{ $u->last_device ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- 2. Riwayat Aktivitas Detail --}}
    <div>
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            2. Riwayat Aktivitas User ({{ $logs->count() }} Baris)
        </div>
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Waktu ({{ kdkmp_tz_label() }})</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-32">User &amp; Role</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-28">Modul &amp; Aksi</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Keterangan Aktivitas</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-40">IP &amp; Provider (ISP)</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left w-32">Perangkat</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $idx => $log)
                    @php
                        $connType = $log->connection_type ?: 'Lokal';
                        $badgeCls = $connType === 'Seluler' ? 'bg-amber-100 text-amber-800' : ($connType === 'Broadband Wi-Fi' ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-600');
                        $badgeLbl = $connType === 'Broadband Wi-Fi' ? 'Wi-Fi/Broadband' : $connType;
                        $printTz = $tz ?? 'Asia/Jakarta';
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 text-center align-top">{{ $idx + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top font-mono text-[9px]">{{ $log->created_at ? $log->created_at->copy()->setTimezone($printTz)->format('d/m/Y H:i:s') : '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div class="font-bold text-slate-900">{{ $log->user?->name ?? 'Sistem' }}</div>
                            <div class="text-[9px] text-slate-500">{{ $log->user?->role_jabatan ?? '-' }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div class="font-bold text-[#134E5E]">{{ $log->action }}</div>
                            <div class="text-[9px] text-slate-500">{{ $log->module }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 align-top">{{ $log->description }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div>
                                <span class="font-mono font-bold text-[9.5px]">{{ $log->ip_address ?: '-' }}</span>
                                <span class="px-1 py-0.2 rounded text-[8.5px] font-bold {{ $badgeCls }}">{{ $badgeLbl }}</span>
                            </div>
                            <div class="text-[9px] text-sky-700">{{ $log->isp_name ?: '-' }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1 align-top text-[9px]">{{ $log->device_info ?: '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="border border-slate-300 px-3 py-5 text-center text-slate-400">
                            Tidak ada catatan aktivitas sesuai filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Blok Tanda Tangan dengan Kabupaten/Kota dari Pengaturan --}}
    <div class="grid grid-cols-3 gap-6 mt-8 text-[11px] text-center break-inside-avoid">
        <div></div>
        <div></div>
        <div>
            <div>{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
            <div>Disahkan oleh, <strong>Manajer KDKMP</strong></div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-900">( {{ $printedBy }} )</div>
        </div>
    </div>
@endsection
