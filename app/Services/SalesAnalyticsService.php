<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SalesAnalyticsService
{
    public function paginateCollection(Collection $items, int $perPage, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $total = $items->count();
        $slice = $items->forPage($page, $perPage)->values();

        return (new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        ));
    }

    /**
     * Sebaran Barang Subsidi (termasuk produk is_subsidi dan is_pupuk_subsidi).
     */
    public function buildSubsidiDistribution(
        string $startDate,
        string $endDate,
        ?int $productId = null,
        string $segmen = '',
        string $wilayah = '',
        string $q = '',
        ?int $paymentMethodId = null,
        string $tipePembayaran = '',
        string $rtFilter = '',
        string $rwFilter = ''
    ): array {
        $subsidiProducts = Product::with('unit')
            ->where(function ($sub) {
                $sub->where('is_subsidi', true)->orWhere('is_pupuk_subsidi', true);
            })
            ->orderBy('nama')
            ->get();

        $subsidiIds = $subsidiProducts->pluck('id')->all();

        $salesQuery = Sale::with(['customer', 'cashier', 'paymentMethod', 'items.product.unit'])
            ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->whereHas('items', function ($iq) use ($subsidiIds, $productId) {
                if ($productId) {
                    $iq->where('product_id', $productId);
                } else {
                    $iq->whereIn('product_id', $subsidiIds ?: [0]);
                }
            });
        if ($paymentMethodId) {
            $salesQuery->where('payment_method_id', $paymentMethodId);
        } elseif ($tipePembayaran !== '' && in_array($tipePembayaran, ['tunai', 'non_tunai'], true)) {
            $salesQuery->where('tipe_pembayaran', $tipePembayaran);
        }
        $sales = $salesQuery->latest('tanggal_transaksi')->get();

        $filteredSales = $sales->filter(function (Sale $s) use ($segmen, $wilayah, $rtFilter, $rwFilter) {
            if (! $this->matchesCustomerFilters($s, $segmen, $wilayah, $rtFilter, $rwFilter)) {
                return false;
            }

            return true;
        })->values();

        $productBuckets = [];
        $wilayahStats = [
            'Warga Desa' => ['label' => 'Warga Desa', 'qty' => 0.0, 'transaksi' => 0, 'nilai' => 0.0],
            'Luar Desa' => ['label' => 'Luar Desa', 'qty' => 0.0, 'transaksi' => 0, 'nilai' => 0.0],
            'Umum (Tanpa Profil)' => ['label' => 'Umum (Tanpa Profil)', 'qty' => 0.0, 'transaksi' => 0, 'nilai' => 0.0],
        ];

        $customerGroups = [];
        $totalQtyAll = 0.0;
        $totalNilaiAll = 0.0;

        foreach ($filteredSales as $sale) {
            $cust = $sale->customer;
            $cKey = $cust ? 'cust-'.$cust->id : 'umum';
            $wilKey = $cust
                ? ($cust->asal_wilayah === 'Warga Desa' ? 'Warga Desa' : 'Luar Desa')
                : 'Umum (Tanpa Profil)';

            $matchingItems = $sale->items->filter(function ($it) use ($subsidiIds, $productId) {
                if ($productId) {
                    return (int) $it->product_id === (int) $productId;
                }

                return in_array((int) $it->product_id, $subsidiIds, true)
                    || (bool) ($it->product?->is_subsidi)
                    || (bool) ($it->product?->is_pupuk_subsidi);
            });

            if ($matchingItems->isEmpty()) {
                continue;
            }

            $saleQty = (float) $matchingItems->sum('qty');
            $saleVal = (float) $matchingItems->sum('subtotal');

            $totalQtyAll += $saleQty;
            $totalNilaiAll += $saleVal;

            $wilayahStats[$wilKey]['qty'] += $saleQty;
            $wilayahStats[$wilKey]['transaksi']++;
            $wilayahStats[$wilKey]['nilai'] += $saleVal;

            foreach ($matchingItems as $it) {
                $pid = (string) $it->product_id;
                if (! isset($productBuckets[$pid])) {
                    $productBuckets[$pid] = [
                        'product_id' => $it->product_id,
                        'nama' => $it->product?->nama ?? '-',
                        'sku' => $it->product?->sku ?? '-',
                        'satuan' => $it->product?->unit?->nama ?? '',
                        'is_pupuk' => (bool) ($it->product?->is_pupuk_subsidi),
                        'qty' => 0.0,
                        'nilai' => 0.0,
                        'warga_desa_qty' => 0.0,
                    ];
                }
                $productBuckets[$pid]['qty'] += (float) $it->qty;
                $productBuckets[$pid]['nilai'] += (float) $it->subtotal;
                if ($wilKey === 'Warga Desa') {
                    $productBuckets[$pid]['warga_desa_qty'] += (float) $it->qty;
                }
            }

            if (! isset($customerGroups[$cKey])) {
                $customerGroups[$cKey] = [
                    'key' => $cKey,
                    'customer_id' => $cust?->id,
                    'nama' => $cust?->nama_lengkap ?? 'Pembeli Umum',
                    'wilayah' => $cust?->asal_wilayah ?? 'Umum (Tanpa Profil)',
                    'rt' => $cust?->rt ?: '',
                    'rw' => $cust?->rw ?: '',
                    'rt_rw' => $cust ? $cust->rt_rw_label : '-',
                    'is_warga_desa' => ($cust?->asal_wilayah ?? '') === 'Warga Desa',
                    'is_anggota' => (bool) ($cust?->is_anggota_koperasi ?? false),
                    'is_petani' => (bool) ($cust?->is_petani_erdkk ?? false),
                    'nik_masked' => $cust?->nik_masked ?? '-',
                    'poktan' => $cust?->nama_poktan ?? '-',
                    'no_wa' => $cust?->no_whatsapp ?? '',
                    'jumlah_transaksi' => 0,
                    'total_qty' => 0.0,
                    'total_belanja' => 0.0,
                    'product_totals' => [],
                    'transactions' => [],
                ];
            }

            $customerGroups[$cKey]['jumlah_transaksi']++;
            $customerGroups[$cKey]['total_qty'] += $saleQty;
            $customerGroups[$cKey]['total_belanja'] += $saleVal;

            $saleItemsFmt = [];
            foreach ($matchingItems as $it) {
                $pLabel = ($it->product?->nama ?? '-').' ('.($it->product?->unit?->nama ?? '').')';
                $customerGroups[$cKey]['product_totals'][$pLabel] = ($customerGroups[$cKey]['product_totals'][$pLabel] ?? 0.0) + (float) $it->qty;
                $saleItemsFmt[] = [
                    'nama' => $it->product?->nama ?? '-',
                    'sku' => $it->product?->sku ?? '-',
                    'satuan' => $it->product?->unit?->nama ?? '',
                    'qty_fmt' => $this->fmtNum((float) $it->qty),
                    'harga_rp' => rupiah($it->harga_satuan),
                    'subtotal_rp' => rupiah($it->subtotal),
                ];
            }

            $customerGroups[$cKey]['transactions'][] = [
                'id' => $sale->id,
                'no_nota' => $sale->no_nota,
                'tanggal' => format_tanggal_id($sale->tanggal_transaksi, true),
                'metode' => $sale->paymentMethod?->nama ?? $sale->tipe_pembayaran,
                'total_rp' => rupiah($saleVal),
                'catatan' => $sale->catatan ?: '-',
                'pupuk_info' => $sale->has_pupuk_subsidi ? "{$sale->musim_tanam} ({$sale->status_pengambilan_pupuk})" : '-',
                'items' => $saleItemsFmt,
            ];
        }

        $rows = collect(array_values($customerGroups))
            ->map(function (array $row) {
                $summaryParts = [];
                foreach ($row['product_totals'] as $name => $qty) {
                    $summaryParts[] = "{$name} × ".$this->fmtNum($qty);
                }
                $row['total_qty_fmt'] = $this->fmtNum($row['total_qty']);
                $row['total_belanja_rp'] = rupiah($row['total_belanja']);
                $row['items_summary'] = implode(', ', $summaryParts) ?: '-';
                unset($row['product_totals']);

                return $row;
            })
            ->filter(function (array $row) use ($q) {
                if ($q === '') {
                    return true;
                }
                $needle = mb_strtolower($q);

                return str_contains(mb_strtolower($row['nama'].' '.$row['wilayah'].' '.$row['rt_rw'].' '.$row['poktan'].' '.$row['items_summary']), $needle);
            })
            ->sortByDesc('jumlah_transaksi')
            ->values();

        $rtRwRecap = $rows
            ->groupBy(fn (array $r) => ($r['rw'] ?: 'ZZZ').'|'.($r['rt'] ?: 'ZZZ').'|'.$r['wilayah'])
            ->sortKeys()
            ->map(function (Collection $grp) {
                $first = $grp->first();
                $hasRtRw = ($first['rt'] ?? '') !== '' || ($first['rw'] ?? '') !== '';
                $qty = (float) $grp->sum('total_qty');
                $nilai = (float) $grp->sum('total_belanja');

                return [
                    'rt' => $first['rt'] ?: '-',
                    'rw' => $first['rw'] ?: '-',
                    'label' => $hasRtRw ? ($first['rt_rw'] ?: '-') : ($first['wilayah'] ?: 'Tanpa RT/RW'),
                    'wilayah' => $first['wilayah'] ?: '-',
                    'konsumen_count' => $grp->count(),
                    'transaksi' => (int) $grp->sum('jumlah_transaksi'),
                    'qty' => $qty,
                    'qty_fmt' => $this->fmtNum($qty),
                    'nilai' => $nilai,
                    'nilai_rp' => rupiah($nilai),
                ];
            })
            ->values();

        $productChart = collect(array_values($productBuckets))
            ->map(function (array $b) use ($totalQtyAll) {
                $b['qty_fmt'] = $this->fmtNum($b['qty']);
                $b['nilai_rp'] = rupiah($b['nilai']);
                $b['pct'] = $totalQtyAll > 0 ? round(($b['qty'] / $totalQtyAll) * 100, 1) : 0;
                $b['warga_desa_pct'] = $b['qty'] > 0 ? round(($b['warga_desa_qty'] / $b['qty']) * 100, 1) : 0;

                return $b;
            })
            ->sortByDesc('qty')
            ->values();

        $wilayahChart = collect(array_values($wilayahStats))->map(function (array $w) use ($totalQtyAll) {
            $w['qty_fmt'] = $this->fmtNum($w['qty']);
            $w['nilai_rp'] = rupiah($w['nilai']);
            $w['pct'] = $totalQtyAll > 0 ? round(($w['qty'] / $totalQtyAll) * 100, 1) : 0;

            return $w;
        })->values();

        $trendChart = $this->buildSubsidiTrendSeries(
            startDate: $startDate,
            endDate: $endDate,
            subsidiProducts: $subsidiProducts,
            selectedProductId: $productId,
            segmen: $segmen,
            wilayah: $wilayah,
            q: $q,
            paymentMethodId: $paymentMethodId,
            tipePembayaran: $tipePembayaran,
            rtFilter: $rtFilter,
            rwFilter: $rwFilter,
            baseSales: $productId === null ? $filteredSales : null
        );

        return [
            'subsidiProducts' => $subsidiProducts,
            'rows' => $rows,
            'rtRwRecap' => $rtRwRecap,
            'productChart' => $productChart,
            'wilayahChart' => $wilayahChart,
            'trendChart' => $trendChart,
            'summary' => [
                'total_konsumen' => $rows->count(),
                'total_transaksi' => $rows->sum('jumlah_transaksi'),
                'total_qty' => $totalQtyAll,
                'total_qty_fmt' => $this->fmtNum($totalQtyAll),
                'total_nilai' => $totalNilaiAll,
                'total_nilai_rp' => rupiah($totalNilaiAll),
                'warga_desa_pct' => ($wilayahChart->firstWhere('label', 'Warga Desa')['pct'] ?? 0),
                'warga_desa_konsumen' => $rows->where('is_warga_desa', true)->count(),
            ],
        ];
    }

    /**
     * Riwayat Pembelian Customer (semua barang / segmen: anggota, petani, warga desa, warga luar).
     */
    public function buildCustomerPurchaseHistory(
        string $startDate,
        string $endDate,
        string $segmen = '',
        string $wilayah = '',
        string $q = '',
        string $proofStatus = '',
        string $rtFilter = '',
        string $rwFilter = '',
        string $sumberBarang = ''
    ): array {
        $sales = Sale::with(['customer', 'cashier', 'paymentMethod', 'items.product.unit'])
            ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->latest('tanggal_transaksi')
            ->get()
            ->filter(function (Sale $s) use ($segmen, $wilayah, $proofStatus, $rtFilter, $rwFilter) {
                if (! $this->matchesCustomerFilters($s, $segmen, $wilayah, $rtFilter, $rwFilter)) {
                    return false;
                }
                $proofCount = count((array) ($s->proof_files ?? []));
                if ($proofStatus === 'has_proof' && $proofCount === 0) {
                    return false;
                }
                if ($proofStatus === 'missing_proof' && $proofCount > 0) {
                    return false;
                }

                return true;
            })
            ->values();

        $groups = [];
        $saleMeta = [];
        foreach ($sales as $sale) {
            if ($sumberBarang !== '') {
                $matchingItems = $sale->items->filter(
                    fn ($it) => strtoupper((string) ($it->product?->sumber_barang ?: $it->sumber_barang)) === $sumberBarang
                );
                if ($matchingItems->isEmpty()) {
                    continue;
                }
                $saleOmzet = (float) $matchingItems->sum('subtotal');
                $saleQty = (float) $matchingItems->sum('qty');
                $saleAgrinas = $sumberBarang === 'AGRINAS' ? $saleOmzet : 0.0;
                $saleUmkm = $sumberBarang === 'UMKM' ? $saleOmzet : 0.0;
            } else {
                $matchingItems = $sale->items;
                $saleOmzet = (float) $sale->total_grand;
                $saleQty = (float) $sale->items->sum('qty');
                $rawAgrinas = (float) $sale->total_agrinas;
                $rawUmkm = (float) $sale->total_umkm;
                if ($rawAgrinas > 0 || $rawUmkm > 0) {
                    $saleAgrinas = $rawAgrinas;
                    $saleUmkm = $rawUmkm;
                } else {
                    $saleAgrinas = (float) $sale->items->filter(
                        fn ($it) => strtoupper((string) ($it->product?->sumber_barang ?: $it->sumber_barang)) === 'AGRINAS'
                    )->sum('subtotal');
                    $saleUmkm = (float) $sale->items->filter(
                        fn ($it) => strtoupper((string) ($it->product?->sumber_barang ?: $it->sumber_barang)) === 'UMKM'
                    )->sum('subtotal');
                }
            }

            $cust = $sale->customer;
            $key = $cust ? 'cust-'.$cust->id : 'umum';

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'customer_id' => $cust?->id,
                    'nama' => $cust?->nama_lengkap ?? 'Pembeli Umum',
                    'wilayah' => $cust?->asal_wilayah ?? 'Umum (Tanpa Profil)',
                    'rt' => $cust?->rt ?: '',
                    'rw' => $cust?->rw ?: '',
                    'rt_rw' => $cust ? $cust->rt_rw_label : '-',
                    'is_anggota' => (bool) ($cust?->is_anggota_koperasi ?? false),
                    'is_petani' => (bool) ($cust?->is_petani_erdkk ?? false),
                    'poktan' => $cust?->nama_poktan ?? '-',
                    'nik_masked' => $cust?->nik_masked ?? '-',
                    'no_wa' => $cust?->no_whatsapp ?? '',
                    'jumlah_transaksi' => 0,
                    'total_qty' => 0.0,
                    'total_belanja' => 0.0,
                    'total_proof_files' => 0,
                    'proof_trx_count' => 0,
                    'missing_proof_trx_count' => 0,
                    'proof_sources' => [],
                    'last_purchase_at' => format_tanggal_id($sale->tanggal_transaksi, true),
                    'prod_totals' => [],
                    'transactions' => [],
                ];
            }

            $groups[$key]['jumlah_transaksi']++;
            $groups[$key]['total_qty'] += $saleQty;
            $groups[$key]['total_belanja'] += $saleOmzet;

            $saleSubsidi = (float) $matchingItems->filter(
                fn ($it) => (bool) ($it->product?->is_subsidi || $it->product?->is_pupuk_subsidi)
            )->sum('subtotal');
            if ($matchingItems->isEmpty() && $saleOmzet > 0 && $sale->has_pupuk_subsidi) {
                $saleSubsidi = $saleOmzet;
            }
            $saleSubsidi = min($saleOmzet, $saleSubsidi);
            $saleNonSubsidi = max(0.0, $saleOmzet - $saleSubsidi);

            $saleMeta[] = [
                'sale' => $sale,
                'cKey' => $key,
                'omzet' => $saleOmzet,
                'agrinas' => $saleAgrinas,
                'umkm' => $saleUmkm,
                'subsidi' => $saleSubsidi,
                'non_subsidi' => $saleNonSubsidi,
            ];

            $proofsRaw = collect((array) ($sale->proof_files ?? []))
                ->filter(fn ($f) => is_array($f) && ! empty($f['file_id']))
                ->values();
            $proofCount = $proofsRaw->count();

            $groups[$key]['total_proof_files'] += $proofCount;
            if ($proofCount > 0) {
                $groups[$key]['proof_trx_count']++;
                if (! empty($sale->external_app_source) && ! in_array($sale->external_app_source, $groups[$key]['proof_sources'], true)) {
                    $groups[$key]['proof_sources'][] = $sale->external_app_source;
                }
            } else {
                $groups[$key]['missing_proof_trx_count']++;
            }

            $proofItems = $proofsRaw->map(function (array $p) use ($sale) {
                $pid = (string) ($p['id'] ?? $p['file_id']);
                $bytes = (int) ($p['file_size'] ?? 0);

                return [
                    'id' => $pid,
                    'type' => $p['type'] ?? (($p['mime_type'] ?? '') === 'application/pdf' ? 'pdf' : 'image'),
                    'original_name' => $p['original_name'] ?? 'bukti',
                    'mime_type' => $p['mime_type'] ?? 'image/jpeg',
                    'file_size' => $bytes,
                    'file_size_fmt' => $bytes >= 1048576 ? number_format($bytes / 1048576, 2).' MB' : max(1, (int) round($bytes / 1024)).' KB',
                    'uploaded_by' => $p['uploaded_by'] ?? '-',
                    'uploaded_at' => ! empty($p['uploaded_at']) ? format_tanggal_id($p['uploaded_at'], true) : '-',
                    'stream_url' => route('penjualan.proof.stream', ['sale' => $sale->id, 'proofId' => $pid]),
                    'download_url' => route('penjualan.proof.stream', ['sale' => $sale->id, 'proofId' => $pid, 'download' => 1]),
                ];
            })->values()->all();

            $itemsArr = [];
            foreach ($matchingItems as $it) {
                $name = $it->product?->nama ?? '-';
                $groups[$key]['prod_totals'][$name] = ($groups[$key]['prod_totals'][$name] ?? 0.0) + (float) $it->qty;
                $itemsArr[] = [
                    'nama' => $name,
                    'sku' => $it->product?->sku ?? '-',
                    'sumber' => $it->sumber_barang,
                    'satuan' => $it->product?->unit?->nama ?? '',
                    'qty_fmt' => $this->fmtNum((float) $it->qty),
                    'harga_rp' => rupiah($it->harga_satuan),
                    'subtotal_rp' => rupiah($it->subtotal),
                ];
            }

            $groups[$key]['transactions'][] = [
                'id' => $sale->id,
                'no_nota' => $sale->no_nota,
                'tanggal' => format_tanggal_id($sale->tanggal_transaksi, true),
                'tanggal_iso' => $sale->tanggal_transaksi?->setTimezone(kdkmp_setting('timezone', 'Asia/Jakarta'))->toDateString(),
                'konsumen' => $cust?->nama_lengkap ?? 'Pembeli Umum',
                'kasir' => $sale->cashier?->name ?? '-',
                'metode' => $sale->paymentMethod?->nama ?? $sale->tipe_pembayaran,
                'total_rp' => rupiah($saleOmzet),
                'has_pupuk' => (bool) $sale->has_pupuk_subsidi,
                'pupuk_info' => $sale->has_pupuk_subsidi ? "{$sale->musim_tanam} ({$sale->status_pengambilan_pupuk})" : '-',
                'catatan' => $sale->catatan ?: '-',
                'struk_url' => route('penjualan.struk', $sale),
                'external_app_source' => $sale->external_app_source ?? '',
                'external_ref_number' => $sale->external_ref_number ?? '',
                'proof_count' => $proofCount,
                'proof_files' => $proofItems,
                'upload_url' => route('penjualan.proof.upload', $sale),
                'delete_base_url' => url("/penjualan/{$sale->id}/bukti"),
                'items' => $itemsArr,
            ];
        }

        $rows = collect(array_values($groups))
            ->map(function (array $row) {
                arsort($row['prod_totals']);
                $favorit = array_key_first($row['prod_totals']) ?: '-';
                $itemsSummary = collect($row['prod_totals'])
                    ->take(4)
                    ->map(fn ($q, $n) => "{$n} × ".$this->fmtNum($q))
                    ->implode(', ');
                $row['favorit'] = $favorit;
                $row['items_summary'] = $itemsSummary ?: '-';
                $row['total_qty_fmt'] = $this->fmtNum($row['total_qty']);
                $row['total_belanja_rp'] = rupiah($row['total_belanja']);
                unset($row['prod_totals']);

                return $row;
            })
            ->filter(function (array $row) use ($q) {
                if ($q === '') {
                    return true;
                }
                $needle = mb_strtolower($q);

                return str_contains(mb_strtolower($row['nama'].' '.$row['wilayah'].' '.$row['rt_rw'].' '.$row['poktan'].' '.$row['items_summary']), $needle);
            })
            ->sortByDesc('total_belanja')
            ->values();

        $allowedCustomerKeys = $rows->pluck('key')->flip()->all();
        $chartSalesMeta = collect($saleMeta)
            ->filter(fn (array $m) => isset($allowedCustomerKeys[$m['cKey']]))
            ->values();

        $trendChart = $this->buildCustomerRevenueTrendSeries($startDate, $endDate, $chartSalesMeta);

        return [
            'rows' => $rows,
            'trendChart' => $trendChart,
            'summary' => [
                'total_konsumen' => $rows->count(),
                'total_transaksi' => $rows->sum('jumlah_transaksi'),
                'total_qty_fmt' => $this->fmtNum((float) $rows->sum('total_qty')),
                'total_belanja_rp' => rupiah((float) $rows->sum('total_belanja')),
            ],
        ];
    }

    /**
     * Builder slot waktu grafik tren (Harian <= 62 hari, Bulanan > 62 hari).
     *
     * @return array{0: string, 1: array<int, array<string, string>>}
     */
    private function buildTrendBuckets(Carbon $startC, Carbon $endC): array
    {
        $diffDays = $startC->diffInDays($endC) + 1;
        $granularity = $diffDays > 62 ? 'monthly' : 'daily';

        $monthShorts = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthFulls = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $buckets = [];
        if ($granularity === 'daily') {
            $crossMonth = $startC->format('Y-m') !== $endC->format('Y-m');
            $cursor = $startC->copy();
            while ($cursor->lte($endC)) {
                $key = $cursor->toDateString();
                $buckets[] = [
                    'key' => $key,
                    'label' => $crossMonth ? $cursor->format('d/m') : $cursor->format('d'),
                    'full_label' => format_tanggal_id($key),
                ];
                $cursor->addDay();
            }
        } else {
            $crossYear = $startC->year !== $endC->year;
            $cursor = $startC->copy()->startOfMonth();
            $endMonth = $endC->copy()->startOfMonth();
            while ($cursor->lte($endMonth)) {
                $key = $cursor->format('Y-m');
                $mIdx = $cursor->month - 1;
                $short = ($monthShorts[$mIdx] ?? $cursor->format('M')).($crossYear ? ' '.$cursor->format('y') : '');
                $buckets[] = [
                    'key' => $key,
                    'label' => $short,
                    'full_label' => ($monthFulls[$mIdx] ?? $cursor->format('F')).' '.$cursor->year,
                ];
                $cursor->addMonthNoOverflow();
            }
        }

        return [$granularity, $buckets];
    }

    /**
     * Seri grafik tren omzet untuk Riwayat Pembelian Customer (Sumbu Y = Omzet Rp):
     * - Rentang <= 62 hari: Sumbu X = Tanggal/Hari
     * - Rentang > 62 hari (1 tahun / multi-bulan): Sumbu X = Bulan
     * Menyediakan 3 perspektif analisis:
     * 1. sumber  : Total Omzet, Omzet Agrinas, Omzet UMKM
     * 2. wilayah : Total Omzet, Warga Desa, Luar Desa (+ Pembeli Umum bila ada)
     * 3. subsidi : Total Omzet, Barang Subsidi, Non-Subsidi (Termasuk UMKM)
     */
    private function buildCustomerRevenueTrendSeries(string $startDate, string $endDate, Collection $salesMeta): array
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $startC = Carbon::parse($startDate, $tz)->startOfDay();
        $endC = Carbon::parse($endDate, $tz)->startOfDay();
        if ($endC->lt($startC)) {
            $endC = $startC->copy();
        }

        [$granularity, $buckets] = $this->buildTrendBuckets($startC, $endC);

        $notaCounts = [];
        $seriesBuckets = [];
        $wilayahNotaCounts = [
            'warga_desa' => 0,
            'luar_desa' => 0,
            'umum' => 0,
        ];

        foreach ($salesMeta as $meta) {
            /** @var Sale $sale */
            $sale = $meta['sale'];
            $dt = Carbon::parse($sale->tanggal_transaksi)->timezone($tz);
            $bKey = $granularity === 'daily' ? $dt->toDateString() : $dt->format('Y-m');

            $omzet = (float) $meta['omzet'];
            $agrinas = (float) $meta['agrinas'];
            $umkm = (float) $meta['umkm'];
            $subsidi = (float) ($meta['subsidi'] ?? 0.0);
            $nonSubsidi = (float) ($meta['non_subsidi'] ?? 0.0);
            $cust = $sale->customer;

            $notaCounts[$bKey] = ($notaCounts[$bKey] ?? 0) + 1;
            $seriesBuckets['total'][$bKey] = ($seriesBuckets['total'][$bKey] ?? 0.0) + $omzet;

            if ($agrinas > 0) {
                $seriesBuckets['agrinas'][$bKey] = ($seriesBuckets['agrinas'][$bKey] ?? 0.0) + $agrinas;
            }
            if ($umkm > 0) {
                $seriesBuckets['umkm'][$bKey] = ($seriesBuckets['umkm'][$bKey] ?? 0.0) + $umkm;
            }

            if ($cust === null) {
                $wilayahNotaCounts['umum']++;
                $seriesBuckets['umum'][$bKey] = ($seriesBuckets['umum'][$bKey] ?? 0.0) + $omzet;
            } elseif ($cust->asal_wilayah === 'Warga Desa') {
                $wilayahNotaCounts['warga_desa']++;
                $seriesBuckets['warga_desa'][$bKey] = ($seriesBuckets['warga_desa'][$bKey] ?? 0.0) + $omzet;
            } else {
                $wilayahNotaCounts['luar_desa']++;
                $seriesBuckets['luar_desa'][$bKey] = ($seriesBuckets['luar_desa'][$bKey] ?? 0.0) + $omzet;
            }

            if ($subsidi > 0) {
                $seriesBuckets['subsidi'][$bKey] = ($seriesBuckets['subsidi'][$bKey] ?? 0.0) + $subsidi;
            }
            if ($nonSubsidi > 0) {
                $seriesBuckets['non_subsidi'][$bKey] = ($seriesBuckets['non_subsidi'][$bKey] ?? 0.0) + $nonSubsidi;
            }
        }

        foreach ($buckets as &$b) {
            $b['nota_count'] = (int) ($notaCounts[$b['key']] ?? 0);
        }
        unset($b);

        $buildSeriesList = function (array $defs) use ($seriesBuckets, $buckets): array {
            $out = [];
            foreach ($defs as $key => $def) {
                $map = $seriesBuckets[$key] ?? [];
                $sumOmzet = round((float) array_sum($map), 2);
                if (! empty($def['optional']) && $sumOmzet <= 0) {
                    continue;
                }

                $points = [];
                foreach ($buckets as $b) {
                    $points[] = round((float) ($map[$b['key']] ?? 0.0), 2);
                }

                $out[] = [
                    'key' => $key,
                    'nama' => $def['label'],
                    'color' => $def['color'],
                    'total_omzet' => $sumOmzet,
                    'total_omzet_rp' => rupiah($sumOmzet),
                    'active_default' => true,
                    'points' => $points,
                ];
            }

            return $out;
        };

        $modes = [
            'sumber' => [
                'label' => 'Total • Agrinas • UMKM',
                'subtitle' => 'Perbandingan kontribusi komoditas PT. Agrinas Pangan Nusantara vs produk UMKM Lokal terhadap Total Omzet.',
                'series' => $buildSeriesList([
                    'total' => ['label' => 'Total Omzet', 'color' => '#134E5E'],
                    'agrinas' => ['label' => 'Omzet Agrinas', 'color' => '#0284C7'],
                    'umkm' => ['label' => 'Omzet UMKM', 'color' => '#7C3AED'],
                ]),
            ],
            'wilayah' => [
                'label' => 'Total • Warga Desa • Luar Desa',
                'subtitle' => 'Melihat siapa yang paling sering & besar belanjanya: Warga Desa sendiri vs Luar Desa (termasuk Pembeli Umum jika ada).',
                'series' => $buildSeriesList([
                    'total' => ['label' => 'Total Omzet', 'color' => '#134E5E'],
                    'warga_desa' => ['label' => 'Warga Desa', 'color' => '#16A34A'],
                    'luar_desa' => ['label' => 'Luar Desa', 'color' => '#F59E0B'],
                    'umum' => ['label' => 'Pembeli Umum', 'color' => '#64748B', 'optional' => true],
                ]),
            ],
            'subsidi' => [
                'label' => 'Total • Subsidi • Non-Subsidi (+UMKM)',
                'subtitle' => 'Mengukur ketergantungan gerai pada Barang Subsidi vs daya saing retail umum (Non-Subsidi + seluruh produk UMKM).',
                'series' => $buildSeriesList([
                    'total' => ['label' => 'Total Omzet', 'color' => '#134E5E'],
                    'subsidi' => ['label' => 'Barang Subsidi', 'color' => '#E11D48'],
                    'non_subsidi' => ['label' => 'Non-Subsidi (Termasuk UMKM)', 'color' => '#0D9488'],
                ]),
            ],
        ];

        $totalSum = round((float) array_sum($seriesBuckets['total'] ?? []), 2);
        $pctOf = static fn (string $k): float => $totalSum > 0
            ? round((array_sum($seriesBuckets[$k] ?? []) / $totalSum) * 100, 1)
            : 0.0;

        $insights = [
            'total_omzet' => $totalSum,
            'agrinas_pct' => $pctOf('agrinas'),
            'umkm_pct' => $pctOf('umkm'),
            'warga_desa_pct' => $pctOf('warga_desa'),
            'luar_desa_pct' => $pctOf('luar_desa'),
            'umum_pct' => $pctOf('umum'),
            'warga_desa_nota' => $wilayahNotaCounts['warga_desa'],
            'luar_desa_nota' => $wilayahNotaCounts['luar_desa'],
            'umum_nota' => $wilayahNotaCounts['umum'],
            'subsidi_pct' => $pctOf('subsidi'),
            'non_subsidi_pct' => $pctOf('non_subsidi'),
        ];

        return [
            'granularity' => $granularity,
            'axis_title' => $granularity === 'monthly' ? 'Bulan (Jan–Des)' : 'Hari / Tanggal',
            'buckets' => $buckets,
            'series' => $modes['sumber']['series'],
            'modes' => $modes,
            'insights' => $insights,
        ];
    }

    /**
     * Seri grafik tren penjualan barang subsidi:
     * - Rentang <= 62 hari (Bulan Ini / Minggu Ini / Bulan Lalu): Sumbu X = Hari/Tanggal
     * - Rentang > 62 hari (Tahun Ini / Multi-bulan): Sumbu X = Bulan
     * Memuat seluruh produk subsidi yang sesuai filter konsumen agar user dapat ON/OFF produk pembanding di UI.
     */
    private function buildSubsidiTrendSeries(
        string $startDate,
        string $endDate,
        Collection $subsidiProducts,
        ?int $selectedProductId,
        string $segmen,
        string $wilayah,
        string $q,
        ?int $paymentMethodId,
        string $tipePembayaran,
        string $rtFilter,
        string $rwFilter,
        ?Collection $baseSales = null
    ): array {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $startC = Carbon::parse($startDate, $tz)->startOfDay();
        $endC = Carbon::parse($endDate, $tz)->startOfDay();
        if ($endC->lt($startC)) {
            $endC = $startC->copy();
        }

        $subsidiIds = $subsidiProducts->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($baseSales !== null) {
            $sales = $baseSales;
        } else {
            $salesQuery = Sale::with(['customer', 'items.product.unit'])
                ->whereBetween('tanggal_transaksi', [$startC->toDateString().' 00:00:00', $endC->toDateString().' 23:59:59'])
                ->whereHas('items', fn ($iq) => $iq->whereIn('product_id', $subsidiIds ?: [0]));

            if ($paymentMethodId) {
                $salesQuery->where('payment_method_id', $paymentMethodId);
            } elseif ($tipePembayaran !== '' && in_array($tipePembayaran, ['tunai', 'non_tunai'], true)) {
                $salesQuery->where('tipe_pembayaran', $tipePembayaran);
            }

            $sales = $salesQuery->orderBy('tanggal_transaksi')->get()
                ->filter(fn (Sale $s) => $this->matchesCustomerFilters($s, $segmen, $wilayah, $rtFilter, $rwFilter))
                ->values();
        }

        $needle = mb_strtolower(trim($q));
        if ($needle !== '') {
            $sales = $sales->filter(function (Sale $s) use ($needle, $subsidiIds) {
                $c = $s->customer;
                $haystack = mb_strtolower(implode(' ', [
                    $c?->nama_lengkap ?? 'Pembeli Umum',
                    $c?->asal_wilayah ?? '',
                    $c ? $c->rt_rw_label : '',
                    $c?->nama_poktan ?? '',
                    $s->items->filter(fn ($it) => in_array((int) $it->product_id, $subsidiIds, true))
                        ->map(fn ($it) => $it->product?->nama ?? '')
                        ->implode(' '),
                ]));

                return str_contains($haystack, $needle);
            })->values();
        }

        [$granularity, $buckets] = $this->buildTrendBuckets($startC, $endC);

        $bucketTotals = []; // [product_id][bucket_key] => qty
        foreach ($sales as $sale) {
            $dt = Carbon::parse($sale->tanggal_transaksi)->timezone($tz);
            $bKey = $granularity === 'daily' ? $dt->toDateString() : $dt->format('Y-m');

            foreach ($sale->items as $it) {
                $pid = (int) $it->product_id;
                if (! in_array($pid, $subsidiIds, true)) {
                    continue;
                }
                $bucketTotals[$pid][$bKey] = ($bucketTotals[$pid][$bKey] ?? 0.0) + (float) $it->qty;
            }
        }

        $palette = ['#16A34A', '#134E5E', '#F59E0B', '#0284C7', '#E11D48', '#7C3AED', '#0D9488', '#EA580C'];
        $series = [];
        foreach ($subsidiProducts as $idx => $prod) {
            $pid = (int) $prod->id;
            $prodMap = $bucketTotals[$pid] ?? [];
            $sumQty = (float) array_sum($prodMap);

            // Tampilkan produk subsidi yang ada penjualan ATAU sedang dipilih di filter dropdown
            if ($sumQty <= 0 && (int) $selectedProductId !== $pid) {
                continue;
            }

            $points = [];
            foreach ($buckets as $b) {
                $points[] = round((float) ($prodMap[$b['key']] ?? 0.0), 2);
            }

            $series[] = [
                'product_id' => $pid,
                'nama' => $prod->nama,
                'sku' => $prod->sku,
                'satuan' => $prod->unit?->nama ?? 'unit',
                'is_pupuk' => (bool) $prod->is_pupuk_subsidi,
                'color' => $palette[count($series) % count($palette)],
                'total_qty' => round($sumQty, 2),
                'total_qty_fmt' => $this->fmtNum($sumQty),
                'active_default' => $selectedProductId ? ($pid === (int) $selectedProductId) : true,
                'points' => $points,
            ];
        }

        return [
            'granularity' => $granularity,
            'axis_title' => $granularity === 'monthly' ? 'Bulan (Jan–Des)' : 'Hari / Tanggal',
            'selected_product_id' => $selectedProductId,
            'buckets' => $buckets,
            'series' => $series,
        ];
    }

    /**
     * Penjualan Barang / Produk Terlaris dalam rentang tanggal & jenis barang.
     */
    public function buildProductSalesAnalytics(
        string $startDate,
        string $endDate,
        string $kategori = '',
        string $sumber = '',
        string $q = '',
        string $sort = 'total_omzet',
        string $dir = 'desc',
        string $segmenBarang = '',
        ?int $paymentMethodId = null,
        ?int $unitId = null
    ): array {
        $salesQuery = Sale::with(['items.product.unit', 'paymentMethod'])
            ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59']);
        if ($paymentMethodId) {
            $salesQuery->where('payment_method_id', $paymentMethodId);
        }
        $sales = $salesQuery->get();

        $segmentTotals = [
            'agrinas_subsidi' => ['label' => 'Agrinas Subsidi', 'qty' => 0.0, 'omzet' => 0.0],
            'agrinas_non_subsidi' => ['label' => 'Agrinas Non-Subsidi', 'qty' => 0.0, 'omzet' => 0.0],
            'umkm' => ['label' => 'UMKM', 'qty' => 0.0, 'omzet' => 0.0],
        ];

        $buckets = [];
        foreach ($sales as $sale) {
            $seenInSale = [];
            foreach ($sale->items as $it) {
                $prod = $it->product;
                if (! $prod) {
                    continue;
                }
                $katDisplay = $prod->kategori_display;
                $segKey = $prod->segment_key;
                if ($kategori !== '' && $katDisplay !== $kategori) {
                    continue;
                }
                if ($sumber !== '' && $prod->sumber_barang !== $sumber) {
                    continue;
                }
                if ($segmenBarang !== '' && $segKey !== $segmenBarang) {
                    continue;
                }
                if ($unitId !== null && (int) $prod->unit_id !== $unitId) {
                    continue;
                }

                $qty = (float) $it->qty;
                $sub = (float) $it->subtotal;

                $segmentTotals[$segKey]['qty'] += $qty;
                $segmentTotals[$segKey]['omzet'] += $sub;

                $pid = (string) $prod->id;
                if (! isset($buckets[$pid])) {
                    $buckets[$pid] = [
                        'product_id' => $prod->id,
                        'sku' => $prod->sku,
                        'barcode' => $prod->barcode ?: '',
                        'nama' => $prod->nama,
                        'kategori' => $katDisplay,
                        'sumber' => $prod->sumber_barang,
                        'segment_key' => $segKey,
                        'segment_label' => $prod->segment_label,
                        'unit_id' => $prod->unit_id,
                        'satuan' => $prod->unit?->nama ?? '',
                        'is_subsidi' => (bool) ($prod->is_subsidi || $prod->is_pupuk_subsidi),
                        'thumb' => $prod->thumbnail_url ?: '',
                        'qty_terjual' => 0.0,
                        'total_omzet' => 0.0,
                        'estimasi_laba' => 0.0,
                        'frekuensi_nota' => 0,
                        'stok_jual_sekarang' => (float) $prod->stok_jual,
                        'stok_jual_fmt' => $this->fmtNum((float) $prod->stok_jual),
                    ];
                }

                $buckets[$pid]['qty_terjual'] += $qty;
                $buckets[$pid]['total_omzet'] += $sub;
                if ($prod->harga_beli !== null && (float) $prod->harga_beli > 0) {
                    $buckets[$pid]['estimasi_laba'] += ($sub - ((float) $prod->harga_beli * $qty));
                }
                if (! isset($seenInSale[$pid])) {
                    $buckets[$pid]['frekuensi_nota']++;
                    $seenInSale[$pid] = true;
                }
            }
        }

        $totalQtyAll = collect($buckets)->sum('qty_terjual');
        $totalOmzetAll = collect($buckets)->sum('total_omzet');

        $rows = collect(array_values($buckets))
            ->filter(function (array $row) use ($q) {
                if ($q === '') {
                    return true;
                }
                $needle = mb_strtolower($q);

                return str_contains(mb_strtolower($row['nama'].' '.$row['sku'].' '.$row['barcode'].' '.$row['kategori']), $needle);
            })
            ->map(function (array $row) use ($totalQtyAll, $totalOmzetAll) {
                $row['qty_fmt'] = $this->fmtNum($row['qty_terjual']);
                $row['omzet_rp'] = rupiah($row['total_omzet']);
                $row['laba_rp'] = rupiah($row['estimasi_laba']);
                $row['qty_pct'] = $totalQtyAll > 0 ? round(($row['qty_terjual'] / $totalQtyAll) * 100, 1) : 0.0;
                $row['omzet_pct'] = $totalOmzetAll > 0 ? round(($row['total_omzet'] / $totalOmzetAll) * 100, 1) : 0.0;

                return $row;
            });

        $sortKey = in_array($sort, ['qty_terjual', 'total_omzet', 'frekuensi_nota', 'nama'], true) ? $sort : 'total_omzet';
        $rows = ($dir === 'asc' ? $rows->sortBy($sortKey) : $rows->sortByDesc($sortKey))->values();

        $top7Omzet = $rows->sortByDesc('total_omzet')->take(7)->values();
        $top7Qty = $rows->sortByDesc('qty_terjual')->take(7)->values();
        $top7Freq = $rows->sortByDesc('frekuensi_nota')->take(7)->values();

        $topOmzet = $top7Omzet->first();
        $topQty = $top7Qty->first();
        $topFreq = $top7Freq->first();
        $hasMixedUnits = $rows->pluck('satuan')->filter()->unique()->count() > 1;

        $segmentCards = collect($segmentTotals)->map(function (array $st, string $key) use ($totalOmzetAll) {
            $st['key'] = $key;
            $st['qty_fmt'] = $this->fmtNum($st['qty']);
            $st['omzet_rp'] = rupiah($st['omzet']);
            $st['pct'] = $totalOmzetAll > 0 ? round(($st['omzet'] / $totalOmzetAll) * 100, 1) : 0.0;

            return $st;
        })->values()->all();

        return [
            'rows' => $rows,
            'topChart' => $top7Omzet,
            'topCharts' => [
                'omzet' => $top7Omzet,
                'qty' => $top7Qty,
                'freq' => $top7Freq,
            ],
            'summary' => [
                'total_jenis' => $rows->count(),
                'total_qty' => $totalQtyAll,
                'total_qty_fmt' => $this->fmtNum($totalQtyAll),
                'total_omzet' => $totalOmzetAll,
                'total_omzet_rp' => rupiah($totalOmzetAll),
                'total_laba_rp' => rupiah((float) $rows->sum('estimasi_laba')),
                'has_mixed_units' => $hasMixedUnits,
                'top_product_nama' => $topOmzet['nama'] ?? '-',
                'top_product_omzet' => $topOmzet['omzet_rp'] ?? rupiah(0),
                'top_product_qty' => isset($topQty) ? ($topQty['qty_fmt'].' '.$topQty['satuan']) : '-',
                'top_qty_nama' => $topQty['nama'] ?? '-',
                'top_freq_nama' => $topFreq['nama'] ?? '-',
                'top_freq_count' => (int) ($topFreq['frekuensi_nota'] ?? 0),
                'segments' => $segmentCards,
            ],
        ];
    }

    public function matchesCustomerFilters(Sale $sale, string $segmen, string $wilayah, string $rtFilter = '', string $rwFilter = ''): bool
    {
        $cust = $sale->customer;

        if ($segmen === 'anggota' && (! $cust || ! $cust->is_anggota_koperasi)) {
            return false;
        }
        if ($segmen === 'petani' && (! $cust || ! $cust->is_petani_erdkk)) {
            return false;
        }
        if ($segmen === 'non_anggota' && $cust && $cust->is_anggota_koperasi) {
            return false;
        }

        if ($wilayah === 'Warga Desa' && (! $cust || $cust->asal_wilayah !== 'Warga Desa')) {
            return false;
        }
        if ($wilayah === 'Luar Desa' && (! $cust || $cust->asal_wilayah !== 'Luar Desa')) {
            return false;
        }
        if ($wilayah === 'umum' && $cust !== null) {
            return false;
        }

        if ($rtFilter !== '' && (! $cust || \App\Models\Customer::normalizeRtRw($cust->rt) !== $rtFilter)) {
            return false;
        }
        if ($rwFilter !== '' && (! $cust || \App\Models\Customer::normalizeRtRw($cust->rw) !== $rwFilter)) {
            return false;
        }

        return true;
    }

    /**
     * Statistik & Perbandingan Penjualan:
     * - Mode 'bulanan': sumbu X adalah Tanggal (1..31) dalam bulan terpilih vs bulan pembanding.
     * - Mode 'tahunan': sumbu X adalah Bulan (Jan..Des) dalam tahun terpilih vs tahun pembanding.
     */
    public function buildSalesStatistics(
        string $periode = 'bulanan',
        int $tahun = 0,
        int $bulan = 0,
        ?int $compareTahun = null,
        ?int $compareBulan = null,
        string $sumber = '',
        string $tipePembayaran = '',
        string $segmenBarang = '',
        ?int $paymentMethodId = null
    ): array {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $now = now($tz);
        $periode = $periode === 'tahunan' ? 'tahunan' : 'bulanan';
        $tahun = $tahun > 0 ? $tahun : (int) $now->year;
        $bulan = ($bulan >= 1 && $bulan <= 12) ? $bulan : (int) $now->month;

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthShorts = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        if ($periode === 'bulanan') {
            $primaryStart = Carbon::create($tahun, $bulan, 1, 0, 0, 0, $tz)->startOfMonth();
            $primaryEnd = $primaryStart->copy()->endOfMonth();

            if ($compareTahun && $compareBulan && $compareBulan >= 1 && $compareBulan <= 12) {
                $compareStart = Carbon::create($compareTahun, $compareBulan, 1, 0, 0, 0, $tz)->startOfMonth();
            } else {
                $compareStart = $primaryStart->copy()->subMonthNoOverflow()->startOfMonth();
            }
            $compareEnd = $compareStart->copy()->endOfMonth();

            $primaryLabel = ($monthNames[$bulan] ?? '').' '.$tahun;
            $compareLabel = ($monthNames[(int) $compareStart->month] ?? '').' '.$compareStart->year;
            $bucketCount = $primaryStart->daysInMonth;
        } else {
            $primaryStart = Carbon::create($tahun, 1, 1, 0, 0, 0, $tz)->startOfYear();
            $primaryEnd = $primaryStart->copy()->endOfYear();

            $compYear = ($compareTahun && $compareTahun > 0) ? $compareTahun : ($tahun - 1);
            $compareStart = Carbon::create($compYear, 1, 1, 0, 0, 0, $tz)->startOfYear();
            $compareEnd = $compareStart->copy()->endOfYear();

            $primaryLabel = 'Tahun '.$tahun;
            $compareLabel = 'Tahun '.$compYear;
            $bucketCount = 12;
        }

        $computeFilteredSaleTotals = function (Sale $sale) use ($sumber, $segmenBarang): ?array {
            $items = $sale->items;
            if ($sumber === 'AGRINAS' || $sumber === 'UMKM') {
                $items = $items->where('sumber_barang', $sumber);
            }
            if ($segmenBarang !== '') {
                $items = $items->filter(fn ($it) => $it->product && $it->product->segment_key === $segmenBarang);
            }

            if (($sumber !== '' || $segmenBarang !== '') && $items->isEmpty()) {
                return null;
            }

            $agrSub = 0.0;
            $agrNonSub = 0.0;
            $umkmSub = 0.0;
            foreach ($items as $it) {
                $segKey = $it->product?->segment_key ?? ($it->sumber_barang === 'AGRINAS' ? 'agrinas_non_subsidi' : 'umkm');
                $sub = (float) $it->subtotal;
                if ($segKey === 'agrinas_subsidi') {
                    $agrSub += $sub;
                } elseif ($segKey === 'agrinas_non_subsidi') {
                    $agrNonSub += $sub;
                } else {
                    $umkmSub += $sub;
                }
            }

            $omzetVal = ($sumber !== '' || $segmenBarang !== '')
                ? ($agrSub + $agrNonSub + $umkmSub)
                : (float) $sale->total_grand;

            return [
                'omzet' => $omzetVal,
                'qty' => (float) $items->sum('qty'),
                'agrinas' => $agrSub + $agrNonSub,
                'agrinas_subsidi' => $agrSub,
                'agrinas_non_subsidi' => $agrNonSub,
                'umkm' => $umkmSub,
            ];
        };

        $buildBaseQuery = function (Carbon $start, Carbon $end) use ($tipePembayaran, $paymentMethodId) {
            $query = Sale::with(['items.product', 'paymentMethod'])
                ->whereBetween('tanggal_transaksi', [$start->toDateString().' 00:00:00', $end->toDateString().' 23:59:59']);
            if ($paymentMethodId) {
                $query->where('payment_method_id', $paymentMethodId);
            } elseif ($tipePembayaran !== '' && in_array($tipePembayaran, ['tunai', 'non_tunai'], true)) {
                $query->where('tipe_pembayaran', $tipePembayaran);
            }

            return $query;
        };

        $fetchBuckets = function (Carbon $start, Carbon $end, bool $isBulanan) use ($buildBaseQuery, $computeFilteredSaleTotals): array {
            $buckets = [];
            $matchedSales = collect();
            foreach ($buildBaseQuery($start, $end)->get() as $sale) {
                $idx = $isBulanan
                    ? (int) $sale->tanggal_transaksi->day
                    : (int) $sale->tanggal_transaksi->month;

                $calc = $computeFilteredSaleTotals($sale);
                if ($calc === null) {
                    continue;
                }

                if (! isset($buckets[$idx])) {
                    $buckets[$idx] = [
                        'transaksi_count' => 0,
                        'qty' => 0.0,
                        'tunai' => 0.0,
                        'non_tunai' => 0.0,
                        'agrinas' => 0.0,
                        'agrinas_subsidi' => 0.0,
                        'agrinas_non_subsidi' => 0.0,
                        'umkm' => 0.0,
                        'omzet' => 0.0,
                    ];
                }

                $matchedSales->push($sale);
                $buckets[$idx]['transaksi_count']++;
                $buckets[$idx]['qty'] += $calc['qty'];
                $buckets[$idx]['omzet'] += $calc['omzet'];
                $buckets[$idx]['agrinas'] += $calc['agrinas'];
                $buckets[$idx]['agrinas_subsidi'] += $calc['agrinas_subsidi'];
                $buckets[$idx]['agrinas_non_subsidi'] += $calc['agrinas_non_subsidi'];
                $buckets[$idx]['umkm'] += $calc['umkm'];
                if ($sale->tipe_pembayaran === 'tunai') {
                    $buckets[$idx]['tunai'] += $calc['omzet'];
                } else {
                    $buckets[$idx]['non_tunai'] += $calc['omzet'];
                }
            }

            return ['buckets' => $buckets, 'sales' => $matchedSales];
        };

        $fetchRangeOmzet = function (Carbon $start, Carbon $end) use ($buildBaseQuery, $computeFilteredSaleTotals): float {
            $total = 0.0;
            foreach ($buildBaseQuery($start, $end)->get() as $sale) {
                $calc = $computeFilteredSaleTotals($sale);
                if ($calc !== null) {
                    $total += $calc['omzet'];
                }
            }

            return $total;
        };

        $primaryRes = $fetchBuckets($primaryStart, $primaryEnd, $periode === 'bulanan');
        $compareRes = $fetchBuckets($compareStart, $compareEnd, $periode === 'bulanan');
        $primaryBuckets = $primaryRes['buckets'];
        $compareBuckets = $compareRes['buckets'];
        $paymentBreakdown = $this->computePaymentMethodBreakdown($primaryRes['sales']);

        if ($periode === 'bulanan') {
            $prevPrimaryInitial = $fetchRangeOmzet($primaryStart->copy()->subDay(), $primaryStart->copy()->subDay());
            $prevCompareInitial = $fetchRangeOmzet($compareStart->copy()->subDay(), $compareStart->copy()->subDay());
        } else {
            $pPrevM = $primaryStart->copy()->subMonthNoOverflow()->startOfMonth();
            $cPrevM = $compareStart->copy()->subMonthNoOverflow()->startOfMonth();
            $prevPrimaryInitial = $fetchRangeOmzet($pPrevM, $pPrevM->copy()->endOfMonth());
            $prevCompareInitial = $fetchRangeOmzet($cPrevM, $cPrevM->copy()->endOfMonth());
        }

        $calcPct = static function (float $current, float $previous): ?float {
            if ($previous > 0) {
                return round((($current - $previous) / $previous) * 100, 2);
            }

            return $current > 0 ? 100.0 : null;
        };

        $rows = collect();
        for ($i = 1; $i <= $bucketCount; $i++) {
            $p = $primaryBuckets[$i] ?? [
                'transaksi_count' => 0, 'qty' => 0.0, 'tunai' => 0.0, 'non_tunai' => 0.0,
                'agrinas' => 0.0, 'agrinas_subsidi' => 0.0, 'agrinas_non_subsidi' => 0.0,
                'umkm' => 0.0, 'omzet' => 0.0,
            ];
            $c = $compareBuckets[$i] ?? ['transaksi_count' => 0, 'omzet' => 0.0];

            $axisLabel = $periode === 'bulanan'
                ? str_pad((string) $i, 2, '0', STR_PAD_LEFT)
                : ($monthShorts[$i] ?? (string) $i);
            $fullLabel = $periode === 'bulanan'
                ? sprintf('%02d %s %d', $i, $monthShorts[$bulan] ?? '', $tahun)
                : (($monthNames[$i] ?? '').' '.$tahun);

            $selisih = $p['omzet'] - $c['omzet'];
            $growthPct = $calcPct((float) $p['omzet'], (float) $c['omzet']);

            // Pertumbuhan hari ini terhadap hari sebelumnya (per kolom masing-masing)
            $prevPrimaryOmzet = $i === 1 ? $prevPrimaryInitial : (float) ($primaryBuckets[$i - 1]['omzet'] ?? 0.0);
            $omzetDodPct = $calcPct((float) $p['omzet'], $prevPrimaryOmzet);

            if ($periode === 'bulanan' && $i > $compareStart->daysInMonth) {
                $compareDodPct = null;
            } else {
                $prevCompareOmzet = $i === 1 ? $prevCompareInitial : (float) ($compareBuckets[$i - 1]['omzet'] ?? 0.0);
                $compareDodPct = $calcPct((float) $c['omzet'], $prevCompareOmzet);
            }

            $rows->push([
                'index' => $i,
                'axis_label' => $axisLabel,
                'full_label' => $fullLabel,
                'transaksi_count' => $p['transaksi_count'],
                'qty_terjual' => $p['qty'],
                'qty_fmt' => $this->fmtNum($p['qty']),
                'tunai' => $p['tunai'],
                'tunai_rp' => rupiah($p['tunai']),
                'non_tunai' => $p['non_tunai'],
                'non_tunai_rp' => rupiah($p['non_tunai']),
                'agrinas' => $p['agrinas'],
                'agrinas_rp' => rupiah($p['agrinas']),
                'agrinas_subsidi' => $p['agrinas_subsidi'],
                'agrinas_subsidi_rp' => rupiah($p['agrinas_subsidi']),
                'agrinas_non_subsidi' => $p['agrinas_non_subsidi'],
                'agrinas_non_subsidi_rp' => rupiah($p['agrinas_non_subsidi']),
                'umkm' => $p['umkm'],
                'umkm_rp' => rupiah($p['umkm']),
                'omzet' => $p['omzet'],
                'omzet_rp' => rupiah($p['omzet']),
                'omzet_dod_pct' => $omzetDodPct,
                'compare_omzet' => $c['omzet'],
                'compare_omzet_rp' => rupiah($c['omzet']),
                'compare_dod_pct' => $compareDodPct,
                'compare_transaksi' => $c['transaksi_count'],
                'selisih' => $selisih,
                'selisih_rp' => rupiah($selisih),
                'growth_pct' => $growthPct,
            ]);
        }

        $totalOmzet = (float) $rows->sum('omzet');
        $compareTotalOmzet = (float) $rows->sum('compare_omzet');
        $selisihTotal = $totalOmzet - $compareTotalOmzet;
        $growthTotal = $compareTotalOmzet > 0
            ? round(($selisihTotal / $compareTotalOmzet) * 100, 2)
            : ($totalOmzet > 0 ? 100.0 : 0.0);

        $peak = $rows->sortByDesc('omzet')->first();
        $maxChartVal = max(1.0, (float) $rows->max('omzet'), (float) $rows->max('compare_omzet'));

        return [
            'rows' => $rows,
            'summary' => [
                'periode' => $periode,
                'tahun' => $tahun,
                'bulan' => $bulan,
                'compare_tahun' => (int) $compareStart->year,
                'compare_bulan' => (int) $compareStart->month,
                'axis_title' => $periode === 'bulanan' ? 'Tanggal (1 s/d '.$bucketCount.')' : 'Bulan (Jan s/d Des)',
                'primary_label' => $primaryLabel,
                'compare_label' => $compareLabel,
                'total_omzet' => $totalOmzet,
                'total_omzet_rp' => rupiah($totalOmzet),
                'compare_total_omzet' => $compareTotalOmzet,
                'compare_total_omzet_rp' => rupiah($compareTotalOmzet),
                'selisih_total' => $selisihTotal,
                'selisih_total_rp' => rupiah($selisihTotal),
                'growth_pct' => $growthTotal,
                'total_transaksi' => (int) $rows->sum('transaksi_count'),
                'total_qty' => (float) $rows->sum('qty_terjual'),
                'total_qty_fmt' => $this->fmtNum((float) $rows->sum('qty_terjual')),
                'total_tunai' => (float) $rows->sum('tunai'),
                'total_tunai_rp' => rupiah((float) $rows->sum('tunai')),
                'total_non_tunai' => (float) $rows->sum('non_tunai'),
                'total_non_tunai_rp' => rupiah((float) $rows->sum('non_tunai')),
                'total_agrinas' => (float) $rows->sum('agrinas'),
                'total_agrinas_rp' => rupiah((float) $rows->sum('agrinas')),
                'total_agrinas_subsidi' => (float) $rows->sum('agrinas_subsidi'),
                'total_agrinas_subsidi_rp' => rupiah((float) $rows->sum('agrinas_subsidi')),
                'total_agrinas_non_subsidi' => (float) $rows->sum('agrinas_non_subsidi'),
                'total_agrinas_non_subsidi_rp' => rupiah((float) $rows->sum('agrinas_non_subsidi')),
                'total_umkm' => (float) $rows->sum('umkm'),
                'total_umkm_rp' => rupiah((float) $rows->sum('umkm')),
                'payment_breakdown' => $paymentBreakdown,
                'peak_label' => $peak ? $peak['full_label'] : '-',
                'peak_omzet_rp' => $peak ? $peak['omzet_rp'] : rupiah(0),
                'avg_omzet_rp' => rupiah($bucketCount > 0 ? $totalOmzet / $bucketCount : 0),
                'max_chart_val' => $maxChartVal,
            ],
        ];
    }

    /**
     * Memecah koleksi transaksi ke 3 segmen barang (Agrinas Subsidi, Agrinas Non-Subsidi, UMKM).
     */
    public function computeSegmentBreakdown(\Illuminate\Support\Collection $sales): array
    {
        $totals = [
            'agrinas_subsidi' => 0.0,
            'agrinas_non_subsidi' => 0.0,
            'umkm' => 0.0,
            'qty_agrinas_subsidi' => 0.0,
            'qty_agrinas_non_subsidi' => 0.0,
            'qty_umkm' => 0.0,
        ];

        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $prod = $item->product;
                $segKey = $prod ? $prod->segment_key : ($item->sumber_barang === 'AGRINAS' ? 'agrinas_non_subsidi' : 'umkm');
                $totals[$segKey] += (float) $item->subtotal;
                $totals['qty_'.$segKey] += (float) $item->qty;
            }
        }

        return $totals;
    }

    /**
     * Rekap metode pembayaran (Tunai + rincian per metode Non-Tunai/spesifik).
     */
    public function computePaymentMethodBreakdown(\Illuminate\Support\Collection $sales): \Illuminate\Support\Collection
    {
        $totalGrand = max(0.0, (float) $sales->sum('total_grand'));
        $methods = PaymentMethod::where('is_active', true)->orderBy('tipe')->orderBy('nama')->get();

        $grouped = $sales->groupBy('payment_method_id');
        $rows = collect();

        foreach ($methods as $pm) {
            $grp = $grouped->get($pm->id, collect());
            $omzet = (float) $grp->sum('total_grand');
            $rows->push([
                'id' => $pm->id,
                'nama' => $pm->nama,
                'tipe' => $pm->tipe,
                'count' => $grp->count(),
                'omzet' => $omzet,
                'omzet_rp' => rupiah($omzet),
                'pct' => $totalGrand > 0 ? round(($omzet / $totalGrand) * 100, 1) : 0.0,
            ]);
        }

        return $rows;
    }

    private function fmtNum(float $num): string
    {
        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',');
    }
}
