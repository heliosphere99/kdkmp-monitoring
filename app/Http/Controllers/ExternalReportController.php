<?php

namespace App\Http\Controllers;

use App\Models\ExternalReport;
use Illuminate\Http\Request;

class ExternalReportController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $kategori = trim((string) $request->query('kategori', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = ExternalReport::with('creator')->where('is_active', true);

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('judul', 'like', "%{$q}%")
                    ->orWhere('url', 'like', "%{$q}%")
                    ->orWhere('deskripsi', 'like', "%{$q}%")
                    ->orWhere('pic_nama', 'like', "%{$q}%")
                    ->orWhere('pic_wa', 'like', "%{$q}%");
            });
        }

        if ($kategori !== '') {
            $query->where('kategori', $kategori);
        }

        if (in_array($sort, ['judul', 'kategori', 'pic_nama', 'urutan', 'created_at'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->orderBy('urutan')->orderBy('judul');
        }

        $reports = $query->paginate($perPage)->withQueryString();
        $categories = ExternalReport::CATEGORIES;
        $totalAll = ExternalReport::where('is_active', true)->count();

        return view('laporan-eksternal.index', compact('reports', 'categories', 'totalAll'));
    }

    public function store(Request $request)
    {
        $data = $this->validateReport($request);
        $data['created_by'] = $request->user()?->id;
        $data['urutan'] = (int) ($data['urutan'] ?? 0);
        $data['is_active'] = true;

        $report = ExternalReport::create($data);

        return redirect()->route('laporan-eksternal.index')
            ->with('success', "Link laporan eksternal \"{$report->judul}\" berhasil ditambahkan.");
    }

    public function update(Request $request, ExternalReport $externalReport)
    {
        $data = $this->validateReport($request);
        $data['urutan'] = (int) ($data['urutan'] ?? $externalReport->urutan ?? 0);

        $externalReport->update($data);

        return redirect()->route('laporan-eksternal.index')
            ->with('success', "Link laporan eksternal \"{$externalReport->judul}\" berhasil diperbarui.");
    }

    public function destroy(ExternalReport $externalReport)
    {
        $title = $externalReport->judul;
        $externalReport->delete();

        return redirect()->route('laporan-eksternal.index')
            ->with('success', "Link laporan eksternal \"{$title}\" berhasil dihapus.");
    }

    private function validateReport(Request $request): array
    {
        $rawUrl = trim((string) $request->input('url', ''));
        if ($rawUrl !== '' && ! preg_match('#^https?://#i', $rawUrl)) {
            $request->merge(['url' => 'https://'.$rawUrl]);
        }

        return $request->validate([
            'judul' => 'required|string|max:150',
            'url' => 'required|url|max:500',
            'kategori' => 'nullable|string|max:60',
            'deskripsi' => 'nullable|string|max:2000',
            'pic_nama' => 'nullable|string|max:120',
            'pic_wa' => 'nullable|string|max:40',
            'urutan' => 'nullable|integer|min:0|max:9999',
        ]);
    }
}
