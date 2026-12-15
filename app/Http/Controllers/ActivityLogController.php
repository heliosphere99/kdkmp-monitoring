<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\ActivityBackfillService;
use App\Services\DynamicConfigService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request, ActivityBackfillService $backfill, DynamicConfigService $configService)
    {
        if (! $request->user()?->isManager()) {
            abort(403, 'Hanya Manajer yang berwenang mengakses Log Aktivitas & Audit Sesi User.');
        }

        if ($configService->get('activity_logs_backfilled_v1') !== '1') {
            $backfill->syncMissingHistoricalLogs(true);
        }

        $filters = $this->extractFilters($request);

        $users = User::query()
            ->orderByDesc('last_seen_at')
            ->orderBy('name')
            ->get();

        $onlineCutoff = now()->subMinutes(5);
        $onlineCount = $users->filter(fn (User $u) => $u->last_seen_at && $u->last_seen_at->gte($onlineCutoff))->count();

        $counts = [
            'all' => UserActivityLog::count(),
            'auth' => UserActivityLog::where('module', 'Autentikasi')->count(),
            'operasional' => UserActivityLog::where('module', '!=', 'Autentikasi')->count(),
        ];

        $logs = $this->buildFilteredQuery($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $modules = UserActivityLog::query()
            ->select('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module');

        $actions = UserActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return view('log-aktivitas.index', compact(
            'users',
            'onlineCount',
            'onlineCutoff',
            'counts',
            'logs',
            'modules',
            'actions',
            'filters'
        ));
    }

    public function syncHistory(Request $request, ActivityBackfillService $backfill)
    {
        if (! $request->user()?->isManager()) {
            abort(403, 'Hanya Manajer yang berwenang menyinkronkan log historis.');
        }

        $added = $backfill->syncMissingHistoricalLogs(true);

        return redirect()
            ->route('log-aktivitas.index', $request->only(['scope', 'user_id', 'module', 'action', 'start_date', 'end_date', 'q']))
            ->with('success', $added > 0
                ? "Berhasil menyinkronkan {$added} catatan riwayat login & operasional historis ke Log Aktivitas."
                : 'Seluruh riwayat login & operasional historis sudah tersinkronisasi.');
    }

    public function exportPdf(Request $request, DynamicConfigService $configService, ActivityBackfillService $backfill)
    {
        if (! $request->user()?->isManager()) {
            abort(403, 'Hanya Manajer yang berwenang mencetak Log Aktivitas User.');
        }

        if ($configService->get('activity_logs_backfilled_v1') !== '1') {
            $backfill->syncMissingHistoricalLogs(true);
        }

        $filters = $this->extractFilters($request);

        $users = User::query()
            ->orderByDesc('last_seen_at')
            ->orderBy('name')
            ->get();

        $logs = $this->buildFilteredQuery($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $printedAt = format_tanggal_id($nowTz, true);
        $printedDateOnly = format_tanggal_id_lengkap($nowTz);
        $printedBy = $request->user()->name;
        $kabupatenKota = $kopData['identitas']['kabupaten_kota'] ?? (trim((string) $configService->get('gerai_kabupaten_nama', '')) ?: 'Indonesia');
        $onlineCutoff = now()->subMinutes(5);

        return view('log-aktivitas.pdf', array_merge($kopData, compact(
            'users',
            'logs',
            'filters',
            'printedAt',
            'printedDateOnly',
            'printedBy',
            'kabupatenKota',
            'onlineCutoff',
            'tz'
        )));
    }

    /**
     * @return array{scope: string, user_id: string, module: string, action: string, start_date: string, end_date: string, q: string}
     */
    private function extractFilters(Request $request): array
    {
        $scope = trim((string) $request->query('scope', 'all'));
        if (! in_array($scope, ['all', 'auth', 'operasional'], true)) {
            $scope = 'all';
        }

        return [
            'scope' => $scope,
            'user_id' => trim((string) $request->query('user_id', '')),
            'module' => trim((string) $request->query('module', '')),
            'action' => trim((string) $request->query('action', '')),
            'start_date' => trim((string) $request->query('start_date', '')),
            'end_date' => trim((string) $request->query('end_date', '')),
            'q' => trim((string) ($request->query('q', ''))),
        ];
    }

    private function buildFilteredQuery(array $filters): Builder
    {
        $query = UserActivityLog::with('user');

        if ($filters['scope'] === 'auth') {
            $query->where('module', 'Autentikasi');
        } elseif ($filters['scope'] === 'operasional') {
            $query->where('module', '!=', 'Autentikasi');
        }

        if ($filters['user_id'] !== '') {
            $query->where('user_id', (int) $filters['user_id']);
        }
        if ($filters['module'] !== '') {
            $query->where('module', $filters['module']);
        }
        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }
        if ($filters['start_date'] !== '') {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }
        if ($filters['end_date'] !== '') {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }
        if ($filters['q'] !== '') {
            $kw = $filters['q'];
            $query->where(function (Builder $sub) use ($kw) {
                $sub->where('ip_address', 'like', "%{$kw}%")
                    ->orWhere('isp_name', 'like', "%{$kw}%")
                    ->orWhere('description', 'like', "%{$kw}%")
                    ->orWhere('device_info', 'like', "%{$kw}%")
                    ->orWhere('action', 'like', "%{$kw}%")
                    ->orWhere('module', 'like', "%{$kw}%");
            });
        }

        return $query;
    }
}
