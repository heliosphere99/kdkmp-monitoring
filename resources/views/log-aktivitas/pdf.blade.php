<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Log Aktivitas &amp; Audit Sesi User</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #0f172a; line-height: 1.35; }
        .kop-table { width: 100%; border-collapse: collapse; border-bottom: 3px double {{ $layout['accent_color'] ?? '#0F4C5C' }}; padding-bottom: 6px; margin-bottom: 10px; }
        .kop-table td { vertical-align: middle; }
        .doc-title { text-align: center; margin: 8px 0 10px; }
        .doc-title h2 { margin: 0; font-size: 13px; color: #0f4c5c; text-transform: uppercase; letter-spacing: .3px; }
        .doc-title p { margin: 3px 0 0; font-size: 8.5px; color: #475569; }
        .section-heading { font-size: 10px; font-weight: bold; color: #0f4c5c; margin: 10px 0 5px; text-transform: uppercase; }
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data-table th, table.data-table td { border: 1px solid #94a3b8; padding: 4px 5px; vertical-align: top; }
        table.data-table th { background: #f1f5f9; color: #0f4c5c; font-weight: bold; text-align: left; }
        .badge { display: inline-block; padding: 1px 4px; border-radius: 3px; font-size: 7.5px; font-weight: bold; border: 1px solid #cbd5e1; }
        .badge-online { background: #dcfce7; color: #166534; border-color: #86efac; }
        .badge-offline { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }
        .badge-seluler { background: #fef3c7; color: #92400e; border-color: #fcd34d; }
        .badge-wifi { background: #e0f2fe; color: #075985; border-color: #7dd3fc; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .sign-table td { vertical-align: top; text-align: center; width: 33.33%; font-size: 9px; }
    </style>
</head>
<body>
    {{-- Kop Surat Resmi KDKMP --}}
    <table class="kop-table">
        <tr>
            <td style="width: 72px; text-align: left;">
                @if(!empty($logoKiriDataUri))
                    <img src="{{ $logoKiriDataUri }}" style="max-height: 54px; max-width: 68px;" alt="Logo">
                @endif
            </td>
            <td style="text-align: center;">
                @if(!empty($identitas['kop_header']))
                    <div style="font-size: 9px; font-weight: bold; color: #334155;">{{ $identitas['kop_header'] }}</div>
                @endif
                <div style="font-size: 14px; font-weight: bold; color: {{ $layout['accent_color'] ?? '#0F4C5C' }};">
                    {{ strtoupper($identitas['gerai_name'] ?: 'KOPERASI DESA MERAH PUTIH') }}
                </div>
                @if(!empty($layout['show_badan_hukum']) && !empty($identitas['badan_hukum']))
                    <div style="font-size: 8px; color: #475569;">{{ $identitas['badan_hukum'] }}</div>
                @endif
                <div style="font-size: 8px; color: #475569;">
                    {{ $identitas['alamat_lengkap'] ?? '' }}
                    @if(!empty($identitas['telepon_wa'])) &bull; Telp/WA: {{ $identitas['telepon_wa'] }} @endif
                </div>
            </td>
            <td style="width: 72px; text-align: right;">
                @if(!empty($layout['show_logo_kanan']) && !empty($logoKananDataUri))
                    <img src="{{ $logoKananDataUri }}" style="max-height: 54px; max-width: 68px;" alt="Logo Kanan">
                @endif
            </td>
        </tr>
    </table>

    <div class="doc-title">
        <h2>Laporan Audit Sesi &amp; Log Aktivitas User</h2>
        <p>
            Dicetak: {{ $printedAt }} oleh {{ $printedBy }}
            @if(($filters['scope'] ?? 'all') === 'auth') &bull; Kategori: Riwayat Login / Logout
            @elseif(($filters['scope'] ?? 'all') === 'operasional') &bull; Kategori: Riwayat Operasional &amp; Modul
            @endif
            @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                &bull; Periode: {{ $filters['start_date'] ?: '...' }} s/d {{ $filters['end_date'] ?: '...' }}
            @endif
            @if(!empty($filters['module'])) &bull; Modul: {{ $filters['module'] }} @endif
            @if(!empty($filters['action'])) &bull; Aksi: {{ $filters['action'] }} @endif
            @if(!empty($filters['q'])) &bull; Kata Kunci: "{{ $filters['q'] }}" @endif
        </p>
    </div>

    <div class="section-heading">1. Ringkasan Status Akun &amp; Sesi Terakhir</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24px; text-align: center;">No</th>
                <th style="width: 120px;">Nama &amp; Jabatan</th>
                <th style="width: 65px; text-align: center;">Status</th>
                <th style="width: 90px;">Last Online</th>
                <th style="width: 90px;">Last Login</th>
                <th style="width: 90px;">Last Logout</th>
                <th style="width: 140px;">IP &amp; Provider (ISP)</th>
                <th>Perangkat</th>
            </tr>
        </thead>
        <tbody>
            @foreach($users as $idx => $u)
                @php
                    $isOnline = $u->last_seen_at && $u->last_seen_at->gte($onlineCutoff);
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td><strong>{{ $u->name }}</strong><br><span style="color:#64748b;">{{ $u->role_jabatan }}</span></td>
                    <td style="text-align: center;">
                        <span class="badge {{ $isOnline ? 'badge-online' : 'badge-offline' }}">
                            {{ $isOnline ? 'ONLINE' : 'OFFLINE' }}
                        </span>
                    </td>
                    <td>{{ $u->last_seen_at ? $u->last_seen_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }}</td>
                    <td>{{ $u->last_login_at ? $u->last_login_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }}</td>
                    <td>{{ $u->last_logout_at ? $u->last_logout_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }}</td>
                    <td>
                        <strong>{{ $u->last_ip ?: '-' }}</strong><br>
                        <span style="color:#0369a1;">{{ $u->last_isp ?: '-' }}</span>
                    </td>
                    <td>{{ $u->last_device ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-heading">2. Riwayat Aktivitas User ({{ $logs->count() }} Baris)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24px; text-align: center;">No</th>
                <th style="width: 85px;">Waktu (WIB)</th>
                <th style="width: 105px;">User &amp; Role</th>
                <th style="width: 95px;">Modul &amp; Aksi</th>
                <th>Keterangan Aktivitas</th>
                <th style="width: 145px;">IP &amp; Provider (ISP)</th>
                <th style="width: 120px;">Perangkat</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $idx => $log)
                @php
                    $connType = $log->connection_type ?: 'Lokal';
                    $badgeCls = $connType === 'Seluler' ? 'badge-seluler' : ($connType === 'Broadband Wi-Fi' ? 'badge-wifi' : 'badge-offline');
                    $badgeLbl = $connType === 'Broadband Wi-Fi' ? 'Wi-Fi/Broadband' : $connType;
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>{{ $log->created_at ? $log->created_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '-' }}</td>
                    <td>
                        <strong>{{ $log->user?->name ?? 'Sistem' }}</strong><br>
                        <span style="color:#64748b;">{{ $log->user?->role_jabatan ?? '-' }}</span>
                    </td>
                    <td>
                        <strong>{{ $log->action }}</strong><br>
                        <span style="color:#475569;">{{ $log->module }}</span>
                    </td>
                    <td>{{ $log->description }}</td>
                    <td>
                        <strong>{{ $log->ip_address ?: '-' }}</strong>
                        <span class="badge {{ $badgeCls }}">{{ $badgeLbl }}</span><br>
                        <span style="color:#0369a1;">{{ $log->isp_name ?: '-' }}</span>
                    </td>
                    <td>{{ $log->device_info ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 12px; color: #64748b;">
                        Tidak ada catatan aktivitas sesuai filter.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="sign-table">
        <tr>
            <td></td>
            <td></td>
            <td>
                Disahkan oleh,<br>
                <strong>Manajer KDKMP</strong>
                <div style="height: 46px;"></div>
                <strong>( {{ $printedBy }} )</strong>
            </td>
        </tr>
    </table>
</body>
</html>
