<?php

namespace App\Services;

use App\Models\AppUpdate;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\GuestBook;
use App\Models\OperationalAgenda;
use App\Models\Sale;
use App\Models\ShiftReconciliation;
use App\Models\Stb;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\UserSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ActivityBackfillService
{
    public function __construct(protected NetworkAuditService $networkAudit)
    {
    }

    /**
     * Backfill missing historical records & session/login data into user_activity_logs idempotently.
     */
    public function syncMissingHistoricalLogs(bool $markSetting = true): int
    {
        if (! Schema::hasTable('user_activity_logs')) {
            return 0;
        }

        $inserted = 0;
        $externalLookupsUsed = 0;

        // Preload existing descriptions per action to prevent duplicate insertions cleanly.
        $existingKeys = UserActivityLog::query()
            ->select(['user_id', 'action', 'description', 'created_at'])
            ->get()
            ->map(function (UserActivityLog $log) {
                return ($log->action ?? '') . '|' . ($log->description ?? '');
            })
            ->flip()
            ->all();

        $resolveNetwork = function (?string $ip, ?string $ua = null, ?string $presetIsp = null, ?string $presetConn = null) use (&$externalLookupsUsed): array {
            $ipStr = trim((string) $ip);
            $device = $ua ? $this->networkAudit->parseDeviceSummary($ua) : 'Riwayat Sistem';

            if ($presetIsp && $presetConn) {
                return [
                    'ip_address' => $ipStr !== '' ? $ipStr : null,
                    'isp_name' => $presetIsp,
                    'connection_type' => $presetConn,
                    'device_info' => $device,
                ];
            }

            if ($ipStr === '') {
                return [
                    'ip_address' => null,
                    'isp_name' => 'Riwayat Operasional Sistem',
                    'connection_type' => 'Sistem',
                    'device_info' => $device,
                ];
            }

            $isPublic = filter_var($ipStr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            if (! $isPublic) {
                return [
                    'ip_address' => $ipStr,
                    'isp_name' => 'Localhost / Jaringan Lokal',
                    'connection_type' => 'Lokal',
                    'device_info' => $device,
                ];
            }

            $cached = Cache::get("ip_isp_{$ipStr}");
            if (is_array($cached) && ! empty($cached['isp_name'])) {
                return [
                    'ip_address' => $ipStr,
                    'isp_name' => $cached['isp_name'],
                    'connection_type' => $cached['connection_type'] ?? 'Broadband Wi-Fi',
                    'device_info' => $device,
                ];
            }

            if ($externalLookupsUsed < 5) {
                $externalLookupsUsed++;
                $info = $this->networkAudit->lookupIpInfo($ipStr);

                return [
                    'ip_address' => $ipStr,
                    'isp_name' => $info['isp_name'],
                    'connection_type' => $info['connection_type'],
                    'device_info' => $device,
                ];
            }

            return [
                'ip_address' => $ipStr,
                'isp_name' => 'Tidak Terdeteksi / Historis',
                'connection_type' => 'Broadband Wi-Fi',
                'device_info' => $device,
            ];
        };

        $appendRow = function (
            ?int $userId,
            string $action,
            string $module,
            string $description,
            mixed $timestamp,
            ?string $ip = null,
            ?string $ua = null,
            ?string $presetIsp = null,
            ?string $presetConn = null,
            ?string $overrideDevice = null
        ) use (&$existingKeys, &$inserted, $resolveNetwork): void {
            $key = $action . '|' . $description;
            if (isset($existingKeys[$key])) {
                return;
            }

            // Also avoid duplicating if exact code (like INV-..., STB-..., v1.x.x) already exists for same action.
            if (preg_match('/((?:INV|STB)-[A-Za-z0-9-]+)/', $description, $m)) {
                $code = $m[1];
                $alreadyHasCode = UserActivityLog::where('action', $action)
                    ->where('description', 'like', "%{$code}%")
                    ->exists();
                if ($alreadyHasCode) {
                    $existingKeys[$key] = true;

                    return;
                }
            }

            $net = $resolveNetwork($ip, $ua, $presetIsp, $presetConn);
            $createdAt = $timestamp ? Carbon::parse($timestamp)->setTimezone('Asia/Jakarta') : now('Asia/Jakarta');

            UserActivityLog::create([
                'user_id' => $userId,
                'action' => $action,
                'module' => $module,
                'description' => $description,
                'ip_address' => $net['ip_address'],
                'isp_name' => $net['isp_name'],
                'connection_type' => $net['connection_type'],
                'device_info' => $overrideDevice ?: $net['device_info'],
                'user_agent' => $ua,
                'created_at' => $createdAt,
            ]);

            $existingKeys[$key] = true;
            $inserted++;
        };

        // 1. Penjualan POS (recent & historical)
        Sale::with('customer')->orderByDesc('id')->limit(300)->get()->each(function (Sale $sale) use ($appendRow) {
            $nominal = number_format((float) $sale->total_grand, 0, ',', '.');
            $konsumen = $sale->customer?->nama_lengkap ? " • Konsumen: {$sale->customer->nama_lengkap}" : '';
            $appendRow(
                $sale->user_id,
                'TRANSAKSI_POS',
                'POS / Penjualan',
                "Penjualan {$sale->no_nota} senilai Rp {$nominal}{$konsumen}",
                $sale->tanggal_transaksi ?? $sale->created_at
            );
        });

        // 2. Penerimaan Barang / STB
        Stb::with('supplier')->orderByDesc('id')->limit(200)->get()->each(function (Stb $stb) use ($appendRow) {
            $supplier = $stb->supplier?->nama ?: '-';
            $appendRow(
                $stb->received_by,
                'INPUT_STB',
                'STB',
                "STB Masuk {$stb->no_stb} dari {$supplier}",
                $stb->tanggal_terima ?? $stb->created_at
            );
        });

        // 3. Buka & Tutup Shift Kasir
        ShiftReconciliation::orderByDesc('id')->limit(150)->get()->each(function (ShiftReconciliation $shift) use ($appendRow) {
            if ($shift->opened_at) {
                $appendRow(
                    $shift->opened_by ?? $shift->user_id,
                    'OPEN_SHIFT',
                    'POS / Penjualan',
                    "Membuka {$shift->shift_nama}",
                    $shift->opened_at
                );
            }
            if ($shift->closed_at) {
                $omzet = number_format((float) $shift->total_penjualan_sistem, 0, ',', '.');
                $fisik = number_format((float) $shift->tunai_fisik_laci, 0, ',', '.');
                $appendRow(
                    $shift->user_id,
                    'CLOSE_SHIFT',
                    'POS / Penjualan',
                    "Menutup {$shift->shift_nama} (Omzet Sistem Rp {$omzet}, Fisik Rp {$fisik})",
                    $shift->closed_at
                );
            }
        });

        // 4. Presensi Pegawai
        Attendance::orderByDesc('id')->limit(200)->get()->each(function (Attendance $att) use ($appendRow) {
            $tipe = strtoupper((string) $att->tipe);
            $appendRow(
                $att->user_id,
                'PRESENSI',
                'Presensi',
                "Presensi {$tipe} ({$att->lokasi_absen}) • {$att->status_ketepatan}",
                $att->waktu_absen ?? $att->created_at,
                $att->ip_address
            );
        });

        // 5. Buku Tamu
        GuestBook::orderByDesc('id')->limit(150)->get()->each(function (GuestBook $gb) use ($appendRow) {
            $inst = $gb->institution ? " ({$gb->institution})" : '';
            $appendRow(
                $gb->created_by,
                'BUKU_TAMU',
                'Buku Tamu',
                "Kunjungan buku tamu: {$gb->guest_name}{$inst}",
                $gb->created_at ?? ($gb->visit_date?->toDateString() . ' ' . ($gb->visit_time ?: '08:00:00')),
                $gb->ip_address
            );
        });

        // 6. Agenda Kalender
        OperationalAgenda::orderByDesc('id')->limit(100)->get()->each(function (OperationalAgenda $ag) use ($appendRow) {
            $appendRow(
                $ag->created_by,
                'AGENDA_KALENDER',
                'Kalender',
                "Agenda kalender: {$ag->title}",
                $ag->created_at ?? $ag->start_date
            );
        });

        // 7. Pembaruan Aplikasi
        AppUpdate::orderByDesc('id')->limit(50)->get()->each(function (AppUpdate $up) use ($appendRow) {
            $appendRow(
                $up->updated_by,
                'UPDATE_APP',
                'Pengaturan',
                "Pembaruan aplikasi v{$up->version} ({$up->files_updated_count} file) — {$up->status}",
                $up->created_at
            );
        });

        // 8. Audit Log Lama (Reveal NIK/KK dll.)
        AuditLog::orderByDesc('id')->limit(100)->get()->each(function (AuditLog $al) use ($appendRow) {
            $desc = trim((string) ($al->description ?? ''));
            if ($desc === '') {
                $desc = "{$al->action} ({$al->target_type} #{$al->target_id})";
            }
            $appendRow(
                $al->user_id,
                'AUDIT_SENSITIF',
                'Keamanan Data',
                $desc,
                $al->created_at,
                $al->ip_address,
                $al->user_agent
            );
        });

        // 9. Sesi Online (UserSession) -> Backfill Riwayat Login & status akun Users bila masih kosong
        UserSession::with('user')->orderByDesc('last_heartbeat_at')->limit(100)->get()->each(function (UserSession $s) use ($appendRow, $resolveNetwork) {
            $user = $s->user;
            if (! $user) {
                return;
            }

            $deviceLabel = trim("{$s->os_name} ({$s->device_type}) • {$s->browser_name}");
            $net = $resolveNetwork($s->ip_address, null, $s->isp_name, $s->connection_type);
            $ts = $s->created_at ?? $s->last_heartbeat_at;

            $hasAnyLogin = UserActivityLog::where('user_id', $user->id)
                ->where('action', 'LOGIN')
                ->exists();

            if (! $hasAnyLogin) {
                $appendRow(
                    $user->id,
                    'LOGIN',
                    'Autentikasi',
                    "Sesi login aktif ({$user->name})",
                    $ts,
                    $s->ip_address,
                    null,
                    $net['isp_name'],
                    $net['connection_type'],
                    $deviceLabel
                );
            }

            // Lengkapi profil presence user jika masih kosong dari sebelum migration
            $updates = [];
            if (! $user->last_seen_at && $s->last_heartbeat_at) {
                $updates['last_seen_at'] = $s->last_heartbeat_at;
            }
            if (! $user->last_login_at && $ts) {
                $updates['last_login_at'] = $ts;
            }
            if (! $user->last_ip && $net['ip_address']) {
                $updates['last_ip'] = $net['ip_address'];
            }
            if (! $user->last_isp && $net['isp_name']) {
                $updates['last_isp'] = $net['isp_name'];
            }
            if (! $user->last_device && $deviceLabel !== '') {
                $updates['last_device'] = $deviceLabel;
            }
            if (! empty($updates)) {
                $user->forceFill($updates)->saveQuietly();
            }
        });

        if ($markSetting) {
            try {
                app(DynamicConfigService::class)->set('activity_logs_backfilled_v1', '1', 'string', 'system');
            } catch (\Throwable) {
            }
        }

        return $inserted;
    }
}
