<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\SaleItem;
use App\Models\SubsidyRule;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SubsidyQuotaService
{
    public function __construct(
        private SecurityCryptoService $crypto,
        private DynamicConfigService $configService
    ) {}

    public function timezone(): string
    {
        return (string) $this->configService->get('timezone', 'Asia/Jakarta');
    }

    /**
     * Cari konsumen dari tabel customers (Nama, NIK 16 digit via nik_hash, atau No. KK 16 digit via kk_hash).
     */
    public function searchCustomers(string $query, int $perPage = 10): LengthAwarePaginator
    {
        $clean = trim($query);
        $digits = preg_replace('/\D+/', '', $clean) ?: '';
        $isExactId = strlen($digits) === 16;
        $hash = $isExactId ? $this->crypto->hash($digits) : null;

        return Customer::query()
            ->where('is_active', true)
            ->when($clean !== '', function ($q) use ($clean, $hash, $digits) {
                $q->where(function ($sub) use ($clean, $hash, $digits) {
                    if ($hash) {
                        $sub->where('nik_hash', $hash)
                            ->orWhere('kk_hash', $hash);
                    }
                    $sub->orWhere('nama_lengkap', 'like', "%{$clean}%");
                    if ($digits !== '' && strlen($digits) >= 4 && strlen($digits) < 16) {
                        $sub->orWhere('nik_masked', 'like', "%{$digits}%")
                            ->orWhere('kk_masked', 'like', "%{$digits}%");
                    }
                });
            })
            ->orderBy('nama_lengkap')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Deteksi apakah pencarian berupa 16-digit No. KK dan kembalikan daftar anggota keluarga terdaftar.
     *
     * @return Collection<int, Customer>
     */
    public function getFamilyMembers(Customer $customer): Collection
    {
        if (! empty($customer->kk_hash)) {
            return Customer::query()
                ->where('is_active', true)
                ->where('kk_hash', $customer->kk_hash)
                ->orderBy('id')
                ->get();
        }

        return collect([$customer]);
    }

    /**
     * Evaluasi seluruh komoditas subsidi aktif (non-pupuk) secara murni read-only dari sales & sale_items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function evaluateAllRulesForCustomer(Customer $customer): array
    {
        $tz = $this->timezone();
        $now = now($tz);
        $familyMembers = $this->getFamilyMembers($customer);
        $familyIds = $familyMembers->pluck('id')->all();
        $hasKkHash = ! empty($customer->kk_hash);

        $rules = SubsidyRule::query()
            ->active()
            ->with(['product.unit'])
            ->whereHas('product', fn ($q) => $q->where('is_active', true)->where('is_subsidi', true)->where('is_pupuk_subsidi', false))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $results = [];
        foreach ($rules as $rule) {
            $results[] = $this->evaluateRule($rule, $customer, $familyMembers, $familyIds, $hasKkHash, $now, $tz);
        }

        return $results;
    }

    /**
     * @param  Collection<int, Customer>  $familyMembers
     * @param  array<int, int>  $familyIds
     * @return array<string, mixed>
     */
    private function evaluateRule(
        SubsidyRule $rule,
        Customer $customer,
        Collection $familyMembers,
        array $familyIds,
        bool $hasKkHash,
        Carbon $now,
        string $tz
    ): array {
        $scopeMode = $rule->scope_mode; // nik | kk | kombinasi
        $checkNik = in_array($scopeMode, ['nik', 'kombinasi'], true);
        $checkKk = in_array($scopeMode, ['kk', 'kombinasi'], true);
        $effectiveFamilyIds = $hasKkHash ? $familyIds : [$customer->id];
        $memberMap = $familyMembers->keyBy('id');

        $layers = [];
        if ($rule->limit_primary_qty !== null && $rule->limit_primary_period) {
            $layers[] = [
                'period' => $rule->limit_primary_period,
                'limit' => (float) $rule->limit_primary_qty,
            ];
        }
        if ($rule->limit_secondary_qty !== null && $rule->limit_secondary_period) {
            $layers[] = [
                'period' => $rule->limit_secondary_period,
                'limit' => (float) $rule->limit_secondary_qty,
            ];
        }

        $layerResults = [];
        $canBuy = true;
        $blockedReasons = [];
        $minRemaining = null;
        $usedByOtherFamily = false;
        $otherMemberNames = [];

        foreach ($layers as $layer) {
            [$start, $end] = $this->periodBounds($layer['period'], $now);
            $startSql = $start->copy()->format('Y-m-d H:i:s');
            $endSql = $end->copy()->format('Y-m-d H:i:s');

            $nikUsed = 0.0;
            $kkUsed = 0.0;
            $otherUsed = 0.0;

            if ($checkNik) {
                $nikUsed = (float) $this->sumQty($rule->product_id, [$customer->id], $startSql, $endSql);
            }
            if ($checkKk) {
                $rows = DB::table('sale_items')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $rule->product_id)
                    ->whereIn('sales.customer_id', $effectiveFamilyIds)
                    ->whereBetween('sales.tanggal_transaksi', [$startSql, $endSql])
                    ->select('sales.customer_id', DB::raw('SUM(sale_items.qty) as total_qty'))
                    ->groupBy('sales.customer_id')
                    ->get();

                foreach ($rows as $r) {
                    $qty = (float) $r->total_qty;
                    $kkUsed += $qty;
                    if ((int) $r->customer_id !== (int) $customer->id && $qty > 0) {
                        $otherUsed += $qty;
                        $usedByOtherFamily = true;
                        $otherName = $memberMap->get((int) $r->customer_id)?->nama_lengkap;
                        if ($otherName && ! in_array($otherName, $otherMemberNames, true)) {
                            $otherMemberNames[] = $otherName;
                        }
                    }
                }
            }

            $limit = $layer['limit'];
            $periodShort = SubsidyRule::PERIOD_SHORT[$layer['period']] ?? $layer['period'];

            $nikRem = $checkNik ? max(0.0, $limit - $nikUsed) : null;
            $kkRem = $checkKk ? max(0.0, $limit - $kkUsed) : null;

            $effectiveRem = match ($scopeMode) {
                'nik' => $nikRem ?? 0.0,
                'kk' => $kkRem ?? 0.0,
                default => min($nikRem ?? $limit, $kkRem ?? $limit),
            };

            $layerBlocked = false;
            if ($checkNik && $nikUsed >= $limit) {
                $layerBlocked = true;
                $blockedReasons[] = "Batas {$periodShort}an per NIK tercapai ({$this->fmtQty($nikUsed)}/{$this->fmtQty($limit)} {$rule->display_unit})";
            }
            if ($checkKk && $kkUsed >= $limit) {
                $layerBlocked = true;
                $blockedReasons[] = "Batas {$periodShort}an per KK tercapai ({$this->fmtQty($kkUsed)}/{$this->fmtQty($limit)} {$rule->display_unit})";
            }

            if ($layerBlocked) {
                $canBuy = false;
            }
            if ($minRemaining === null || $effectiveRem < $minRemaining) {
                $minRemaining = $effectiveRem;
            }

            $layerResults[] = [
                'period' => $layer['period'],
                'period_label' => SubsidyRule::PERIODS[$layer['period']] ?? $layer['period'],
                'period_short' => $periodShort,
                'range_label' => $start->format('d/m').' – '.$end->format('d/m/Y'),
                'limit' => $limit,
                'limit_formatted' => $this->fmtQty($limit),
                'nik_used' => $nikUsed,
                'nik_used_formatted' => $this->fmtQty($nikUsed),
                'kk_used' => $kkUsed,
                'kk_used_formatted' => $this->fmtQty($kkUsed),
                'other_used' => $otherUsed,
                'other_used_formatted' => $this->fmtQty($otherUsed),
                'remaining' => $effectiveRem,
                'remaining_formatted' => $this->fmtQty($effectiveRem),
                'is_blocked' => $layerBlocked,
            ];
        }

        // Ambil transaksi pembelian terakhir sesuai acuan scope barang
        $historyScopeIds = $checkKk ? $effectiveFamilyIds : [$customer->id];
        $lastTx = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.product_id', $rule->product_id)
            ->whereIn('sales.customer_id', $historyScopeIds)
            ->orderByDesc('sales.tanggal_transaksi')
            ->orderByDesc('sales.id')
            ->select('sales.tanggal_transaksi', 'sales.customer_id', 'sales.no_nota', 'sale_items.qty')
            ->first();

        $lastAtFormatted = null;
        $lastByOther = false;
        $lastBuyerName = null;
        $lastQtyFormatted = null;
        if ($lastTx) {
            $dt = Carbon::parse($lastTx->tanggal_transaksi, $tz);
            $lastAtFormatted = $dt->format('d M Y, H:i').' '.kdkmp_tz_label();
            $lastQtyFormatted = $this->fmtQty((float) $lastTx->qty);
            $lastByOther = (int) $lastTx->customer_id !== (int) $customer->id;
            $lastBuyerName = $memberMap->get((int) $lastTx->customer_id)?->nama_lengkap;
        }

        return [
            'rule' => $rule,
            'product_id' => $rule->product_id,
            'product_name' => $rule->display_name,
            'sku' => $rule->product?->sku ?? '-',
            'unit_label' => $rule->display_unit,
            'scope_mode' => $scopeMode,
            'scope_label' => $rule->scope_label,
            'limit_summary' => $rule->limit_summary,
            'can_buy' => $canBuy,
            'status_label' => $canBuy ? 'Boleh Beli' : 'Tidak Bisa / Batas Tercapai',
            'blocked_reasons' => array_values(array_unique($blockedReasons)),
            'remaining_qty' => $minRemaining,
            'remaining_formatted' => $minRemaining !== null ? $this->fmtQty($minRemaining) : '∞',
            'layers' => $layerResults,
            'last_purchased_at' => $lastAtFormatted,
            'last_qty_formatted' => $lastQtyFormatted,
            'last_by_other' => $lastByOther,
            'last_buyer_name' => $lastBuyerName,
            'used_by_other_family' => $usedByOtherFamily,
            'other_member_names' => $otherMemberNames,
            'missing_kk_warning' => $checkKk && ! $hasKkHash,
            'external_notice' => $rule->external_notice,
            'external_url' => $rule->external_url,
            'history_url' => route('cek-subsidi.history', ['rule' => $rule->id, 'customer' => $customer->id]),
        ];
    }

    /**
     * Riwayat pembelian komoditas subsidi (read-only, berpaginasi) dari tabel sales & sale_items.
     */
    public function getPurchaseHistory(SubsidyRule $rule, Customer $customer, int $perPage = 10): LengthAwarePaginator
    {
        $tz = $this->timezone();
        $scopeMode = $rule->scope_mode;
        $usesKk = in_array($scopeMode, ['kk', 'kombinasi'], true) && ! empty($customer->kk_hash);

        $scopeIds = $usesKk
            ? $this->getFamilyMembers($customer)->pluck('id')->all()
            : [$customer->id];

        $paginator = SaleItem::query()
            ->with(['sale.customer:id,nama_lengkap,nik_masked,kk_masked', 'sale.cashier:id,name'])
            ->where('product_id', $rule->product_id)
            ->whereHas('sale', fn ($q) => $q->whereIn('customer_id', $scopeIds))
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->orderByDesc('sales.tanggal_transaksi')
            ->orderByDesc('sales.id')
            ->select('sale_items.*')
            ->paginate($perPage);

        $paginator->getCollection()->transform(function (SaleItem $item) use ($customer, $rule, $tz, $scopeMode) {
            $sale = $item->sale;
            $buyer = $sale?->customer;
            $dt = $sale?->tanggal_transaksi ? $sale->tanggal_transaksi->copy()->timezone($tz) : null;

            return [
                'id' => $item->id,
                'no_nota' => $sale?->no_nota ?? '-',
                'tanggal_wib' => $dt ? $dt->format('d M Y, H:i').' '.kdkmp_tz_label() : '-',
                'qty' => $this->fmtQty((float) $item->qty),
                'unit' => $rule->display_unit,
                'scope_label' => $rule->scope_label,
                'scope_mode' => $scopeMode,
                'buyer_name' => $buyer?->nama_lengkap ?? '-',
                'buyer_nik_masked' => $buyer?->nik_masked ?? '-',
                'buyer_kk_masked' => $buyer?->kk_masked ?? '-',
                'is_other_member' => $buyer ? ((int) $buyer->id !== (int) $customer->id) : false,
                'cashier_name' => $sale?->cashier?->name ?? '-',
            ];
        });

        return $paginator;
    }

    /**
     * @param  array<int, int>  $customerIds
     */
    private function sumQty(int $productId, array $customerIds, string $startSql, string $endSql): float
    {
        if (empty($customerIds)) {
            return 0.0;
        }

        return (float) DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.product_id', $productId)
            ->whereIn('sales.customer_id', $customerIds)
            ->whereBetween('sales.tanggal_transaksi', [$startSql, $endSql])
            ->sum('sale_items.qty');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodBounds(string $period, Carbon $now): array
    {
        return match ($period) {
            'harian' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'mingguan' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfWeek(Carbon::SUNDAY)],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }

    private function fmtQty(float $val): string
    {
        if (abs($val - round($val)) < 0.001) {
            return number_format((int) round($val), 0, ',', '.');
        }

        return rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',');
    }
}
