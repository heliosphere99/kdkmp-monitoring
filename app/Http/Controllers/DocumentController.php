<?php

namespace App\Http\Controllers;

use App\Models\CoopDocument;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = CoopDocument::with('uploader');
        if ($q !== '') {
            $query->where(fn ($sub) => $sub->where('judul', 'like', "%{$q}%")->orWhere('nomor_dokumen', 'like', "%{$q}%")->orWhere('kode_dokumen', 'like', "%{$q}%"));
        }
        if ($kat = $request->query('kategori')) {
            $query->where('kategori', $kat);
        }

        if (in_array($sort, ['judul', 'kategori', 'tanggal_terbit', 'tanggal_berlaku_sampai'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->latest('id');
        }

        $documents = $query->paginate($perPage)->withQueryString();
        return view('dokumen.index', compact('documents'));
    }

    public function store(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'judul' => 'required|string|max:200',
            'kategori' => 'required|in:'.implode(',', CoopDocument::CATEGORIES),
            'nomor_dokumen' => 'nullable|string|max:100',
            'tanggal_terbit' => 'nullable|date',
            'tanggal_berlaku_sampai' => 'nullable|date',
            'keterangan' => 'nullable|string|max:1000',
            'file_type' => 'required|in:pdf,images',
            'pdf_upload' => 'nullable|file|mimes:pdf|max:10240',
            'photos' => 'nullable|array|max:5',
        ]);

        $kode = kdkmp_setting('prefix_dokumen', 'DOK-').now()->format('Ymd').'-'.str_pad((string) (CoopDocument::count() + 1), 3, '0', STR_PAD_LEFT);
        $pdfMeta = null;
        $photos = [];

        if ($data['file_type'] === 'pdf' && $request->hasFile('pdf_upload')) {
            $pdfMeta = $media->storeUploadedFile($request->file('pdf_upload'), 'dokumen', "Dokumen PDF {$data['judul']}");
        } else {
            $photos = $media->processUploaderItems([], $request->input('photos', []), 'dokumen', "Scan Dokumen {$data['judul']}", 5);
        }

        CoopDocument::create([
            'kode_dokumen' => $kode,
            'judul' => $data['judul'],
            'kategori' => $data['kategori'],
            'nomor_dokumen' => $data['nomor_dokumen'] ?? null,
            'tanggal_terbit' => $data['tanggal_terbit'] ?? null,
            'tanggal_berlaku_sampai' => $data['tanggal_berlaku_sampai'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'file_type' => $data['file_type'],
            'pdf_file' => $pdfMeta,
            'photos' => $photos,
            'uploaded_by' => $request->user()->id,
        ]);

        return redirect()->route('dokumen.index')->with('success', 'Dokumen penting koperasi berhasil diarsipkan.');
    }

    public function download(CoopDocument $document)
    {
        if ($document->file_type === 'pdf' && ! empty($document->pdf_file['local_path'])) {
            $abs = public_path($document->pdf_file['local_path']);
            if (file_exists($abs)) {
                return response()->download($abs, ($document->pdf_file['original_name'] ?? "{$document->kode_dokumen}.pdf"));
            }
        }
        $firstPhoto = $document->photos[0]['local_path'] ?? null;
        if ($firstPhoto && file_exists(public_path($firstPhoto))) {
            return response()->download(public_path($firstPhoto));
        }
        return back()->with('error', 'Berkas fisik tidak ditemukan.');
    }

    public function destroy(CoopDocument $document)
    {
        $document->delete();
        return back()->with('success', 'Arsip dokumen dihapus.');
    }
}
