<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRackRequest;
use App\Http\Requests\UpdateRackRequest;
use App\Models\Rack;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;

class RackController extends Controller
{
    protected function ensureModuleEnabled(): void
    {
        abort_if(
            kdkmp_setting('enable_rack_module', '1') !== '1',
            403,
            'Modul Manajemen Rak & Barang Display sedang dinonaktifkan di Master Pengaturan.'
        );
    }

    public function index(Request $request)
    {
        $this->ensureModuleEnabled();

        $q = trim((string) $request->input('q', ''));
        $sort = (string) $request->input('sort', 'code');
        $dir = strtolower((string) $request->input('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $allowedSorts = ['code', 'name', 'levels', 'items_count', 'created_at'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'code';
        }

        $query = Rack::query()->withCount('items');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('location_detail', 'like', "%{$q}%");
            });
        }

        $racks = $query->orderBy($sort, $dir)
            ->orderBy('id', 'asc')
            ->paginate($perPage)
            ->withQueryString();

        $nextCode = Rack::generateNextCode();

        return view('rak.index', compact('racks', 'q', 'sort', 'dir', 'perPage', 'nextCode'));
    }

    public function store(StoreRackRequest $request, HybridMediaService $mediaService)
    {
        $this->ensureModuleEnabled();

        $code = strtoupper(trim((string) $request->input('code', '')));
        if ($code === '') {
            $code = Rack::generateNextCode();
        }

        $photoPath = $this->resolvePhotoUpload($request, $mediaService, 'Rak: '.$request->input('name'));

        $rack = Rack::create([
            'code' => $code,
            'name' => trim((string) $request->input('name')),
            'has_side_a' => $request->boolean('has_side_a'),
            'has_side_b' => $request->boolean('has_side_b'),
            'levels' => (int) $request->input('levels', 4),
            'location_detail' => trim((string) $request->input('location_detail', '')) ?: null,
            'photo_path' => $photoPath,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        if ($request->input('redirect_to') === 'display') {
            return redirect()
                ->route('rak.display.index', ['rack_id' => $rack->id])
                ->with('success', "Rak {$code} ({$rack->name}) berhasil ditambahkan. Silakan susun barang ke rak ini.");
        }

        return back()->with('success', "Rak {$code} berhasil ditambahkan.");
    }

    public function update(UpdateRackRequest $request, Rack $rack, HybridMediaService $mediaService)
    {
        $this->ensureModuleEnabled();

        $photoPath = $rack->photo_path;

        if ($request->boolean('remove_photo')) {
            $this->deleteLocalFile($photoPath);
            $photoPath = null;
        } elseif ($request->has('photo_items__submitted') || is_array($request->input('photo_items'))) {
            $submittedItems = $request->input('photo_items', []);
            $existing = $rack->photo_path ? [['local_path' => $rack->photo_path, 'telegram_file_id' => null]] : [];
            $processed = $mediaService->processUploaderItems(
                $existing,
                is_array($submittedItems) ? $submittedItems : [],
                'rak',
                'Rak: '.$request->input('name'),
                1,
                false
            );
            $newPath = $processed[0]['local_path'] ?? null;
            if ($photoPath && $photoPath !== $newPath) {
                $this->deleteLocalFile($photoPath);
            }
            $photoPath = $newPath;
        } elseif ($request->hasFile('photo')) {
            $newPath = $this->resolvePhotoUpload($request, $mediaService, 'Rak: '.$request->input('name'));
            if ($newPath) {
                $this->deleteLocalFile($photoPath);
                $photoPath = $newPath;
            }
        }

        $rack->update([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'name' => trim((string) $request->input('name')),
            'has_side_a' => $request->boolean('has_side_a'),
            'has_side_b' => $request->boolean('has_side_b'),
            'levels' => (int) $request->input('levels', 4),
            'location_detail' => trim((string) $request->input('location_detail', '')) ?: null,
            'photo_path' => $photoPath,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Data rak {$rack->code} berhasil diperbarui.");
    }

    public function destroy(Rack $rack)
    {
        $this->ensureModuleEnabled();

        $code = $rack->code;
        $this->deleteLocalFile($rack->photo_path);
        $rack->delete();

        return back()->with('success', "Rak {$code} beserta susunan barangnya berhasil dihapus.");
    }

    protected function resolvePhotoUpload(Request $request, HybridMediaService $mediaService, string $caption): ?string
    {
        $photoItems = $request->input('photo_items', []);
        if (is_array($photoItems) && ! empty($photoItems)) {
            $saved = $mediaService->processUploaderItems([], $photoItems, 'rak', $caption, 1, false);
            return $saved[0]['local_path'] ?? null;
        }

        if ($request->hasFile('photo')) {
            $stored = $mediaService->storeUploadedFile($request->file('photo'), 'rak', $caption, false);
            return $stored['local_path'] ?? null;
        }

        return null;
    }

    protected function deleteLocalFile(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }
        $absPath = public_path($relativePath);
        if (is_file($absPath)) {
            @unlink($absPath);
        }
    }
}
