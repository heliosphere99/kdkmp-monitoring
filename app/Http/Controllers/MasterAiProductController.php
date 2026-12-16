<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiQuotaExhaustedException;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Services\ActivityLogger;
use App\Services\GeminiParserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class MasterAiProductController extends Controller
{
    public function scan(Request $request, GeminiParserService $parser)
    {
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'photos.required' => 'Pilih minimal 1 foto layar POS Agrinas untuk dipindai.',
            'photos.*.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 10 MB.',
        ]);

        try {
            $result = $parser->parsePosProductImages($request->file('photos', []), $request->user());

            return response()->json([
                'ok' => true,
                'data' => $result,
                'message' => count($result['items']).' baris barang berhasil dibaca dari '.$result['images_processed'].' foto.',
            ]);
        } catch (GeminiQuotaExhaustedException $e) {
            return response()->json($e->toArray(), 429);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal memindai foto daftar barang POS dengan AI.'),
            ], 422);
        }
    }

    public function commit(Request $request, GeminiParserService $parser)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.action' => ['required', 'in:create,update,skip'],
            'items.*.matched_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.barcode' => ['nullable', 'string', 'max:80'],
            'items.*.nama' => ['nullable', 'string', 'max:200'],
            'items.*.kategori' => ['nullable', 'string', 'max:80'],
            'items.*.satuan' => ['nullable', 'string', 'max:40'],
            'items.*.harga_jual' => ['nullable', 'numeric', 'min:0'],
            'items.*.is_subsidi' => ['nullable', 'boolean'],
            'items.*.is_pupuk_subsidi' => ['nullable', 'boolean'],
            'items.*.is_gas_lpg' => ['nullable', 'boolean'],
            'items.*.is_ppn' => ['nullable', 'boolean'],
        ]);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $actor = $request->user();

        try {
            DB::transaction(function () use ($validated, $parser, $actor, &$created, &$updated, &$skipped) {
            foreach ($validated['items'] as $idx => $row) {
                $action = $row['action'] ?? 'skip';
                if ($action === 'skip') {
                    $skipped++;
                    continue;
                }

                $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                $barcode = trim((string) ($row['barcode'] ?? ''));
                $nama = trim((string) ($row['nama'] ?? ''));

                if ($sku === '' || $nama === '') {
                    throw new \RuntimeException('Baris #'.($idx + 1).': SKU / Kode Produk dan Nama Produk wajib diisi sebelum disimpan.');
                }

                $unit = $parser->resolveOrCreateUnit((string) ($row['satuan'] ?? 'Pcs'));
                $catName = trim((string) ($row['kategori'] ?? '')) ?: 'Sembako';
                $catRecord = Product::resolveCategoryRecord($catName);
                $hargaJual = max(0, (float) ($row['harga_jual'] ?? 0));

                $lowerNama = strtolower($nama);
                $isSubsidi = ! empty($row['is_subsidi']);
                $isPupukSubsidi = ! empty($row['is_pupuk_subsidi'])
                    || ($isSubsidi && (
                        str_contains($lowerNama, 'urea')
                        || str_contains($lowerNama, 'sp-36')
                        || str_contains($lowerNama, 'sp36')
                        || preg_match('/\bza\b/i', $nama) === 1
                        || str_contains($lowerNama, 'npk')
                        || str_contains($lowerNama, 'phonska')
                        || str_contains(strtolower($catName), 'pupuk')
                    ));
                $isGasLpg = ! empty($row['is_gas_lpg'])
                    || str_contains($lowerNama, 'lpg')
                    || str_contains($lowerNama, 'elpiji');

                // Coba temukan produk existing berdasar matched_product_id, SKU, atau Barcode
                $existing = null;
                if (! empty($row['matched_product_id'])) {
                    $existing = Product::find((int) $row['matched_product_id']);
                }
                if (! $existing) {
                    $existing = Product::whereRaw('UPPER(sku) = ?', [$sku])->first();
                }
                if (! $existing && $barcode !== '') {
                    $existing = Product::whereRaw('UPPER(barcode) = ?', [strtoupper($barcode)])->first();
                }

                if ($action === 'update' || $existing) {
                    if (! $existing) {
                        throw new \RuntimeException("Baris #{$idx}: Produk target update (SKU {$sku}) tidak ditemukan.");
                    }

                    $oldJual = (float) $existing->harga_jual;
                    if (abs($oldJual - $hargaJual) >= 0.01) {
                        ProductPriceHistory::create([
                            'product_id' => $existing->id,
                            'harga_beli_lama' => $existing->harga_beli,
                            'harga_beli_baru' => $existing->harga_beli,
                            'harga_jual_lama' => $oldJual,
                            'harga_jual_baru' => $hargaJual,
                            'changed_by' => $actor?->id,
                            'catatan' => 'Update harga dari Scan Foto POS (Gemini AI)',
                            'created_at' => now(),
                        ]);
                    }

                    // Aturan keras: stok_gudang & stok_jual TIDAK pernah diubah dari hasil scan foto POS
                    $existing->update([
                        'barcode' => $barcode !== '' ? $barcode : $existing->barcode,
                        'nama' => $nama,
                        'product_category_id' => $catRecord?->id,
                        'kategori' => $catRecord?->nama ?: $catName,
                        'unit_id' => $unit->id,
                        'is_subsidi' => $isSubsidi,
                        'is_pupuk_subsidi' => $isPupukSubsidi,
                        'is_gas_lpg' => $isGasLpg,
                        'harga_jual' => $hargaJual,
                    ]);
                    $updated++;
                    continue;
                }

                // Aturan keras stok: setiap produk baru wajib stok awal 0 (stok_gudang = 0, stok_jual = 0)
                Product::create([
                    'sku' => $sku,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'qr_payload' => 'KDKMP|'.$sku,
                    'nama' => $nama,
                    'sumber_barang' => 'AGRINAS',
                    'product_category_id' => $catRecord?->id,
                    'kategori' => $catRecord?->nama ?: $catName,
                    'is_subsidi' => $isSubsidi,
                    'is_pupuk_subsidi' => $isPupukSubsidi,
                    'is_gas_lpg' => $isGasLpg,
                    'unit_id' => $unit->id,
                    'harga_beli' => null,
                    'harga_jual' => $hargaJual,
                    'stok_gudang' => 0,
                    'stok_jual' => 0,
                    'stok_kritis' => (float) kdkmp_setting('stok_kritis_default', 5),
                    'is_active' => true,
                ]);
                $created++;
            }
            });
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal menyimpan daftar barang hasil pemindaian AI.'),
            ], 422);
        }

        $msg = "Impor AI Master Produk selesai: {$created} produk baru ditambahkan (stok awal 0), {$updated} diperbarui, {$skipped} dilewati.";
        ActivityLogger::log('IMPORT_MASTER', 'Master Data', $msg, $actor, $request);
        session()->flash('success', $msg);

        return response()->json([
            'ok' => true,
            'message' => $msg,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'redirect' => route('master.index', ['tab' => 'produk']),
        ]);
    }
}
