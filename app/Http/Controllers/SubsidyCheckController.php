<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SubsidyRule;
use App\Services\ActivityLogger;
use App\Services\SecurityCryptoService;
use App\Services\SubsidyQuotaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubsidyCheckController extends Controller
{
    public function index(Request $request, SubsidyQuotaService $quotaService)
    {
        $this->authorizeViewer($request);

        $q = trim((string) $request->query('q', ''));
        $selectedId = (int) $request->query('customer_id', 0);

        $customers = $q !== '' ? $quotaService->searchCustomers($q, 10) : null;
        $selectedCustomer = null;
        $familyMembers = collect();
        $evaluations = [];

        if ($selectedId > 0) {
            $selectedCustomer = Customer::where('is_active', true)->find($selectedId);
        } elseif ($customers && $customers->total() === 1) {
            $selectedCustomer = $customers->first();
        } elseif ($customers && $customers->total() > 1) {
            // Jika pencarian 16-digit tepat 1 KK dengan >1 anggota, tetap tampilkan daftar anggota agar petugas memilih
            $digits = preg_replace('/\D+/', '', $q) ?: '';
            if (strlen($digits) === 16) {
                $first = $customers->first();
                if ($first && $first->kk_hash) {
                    $familyMembers = $quotaService->getFamilyMembers($first);
                }
            }
        }

        if ($selectedCustomer) {
            $familyMembers = $quotaService->getFamilyMembers($selectedCustomer);
            $evaluations = $quotaService->evaluateAllRulesForCustomer($selectedCustomer);
        }

        $canManageRules = $this->canManageRules($request);
        $activeRulesCount = SubsidyRule::active()
            ->whereHas('product', fn ($qr) => $qr->where('is_active', true)->where('is_subsidi', true)->where('is_pupuk_subsidi', false))
            ->count();

        return view('cek-subsidi.index', compact(
            'q',
            'customers',
            'selectedCustomer',
            'familyMembers',
            'evaluations',
            'canManageRules',
            'activeRulesCount'
        ));
    }

    public function searchCustomers(Request $request, SubsidyQuotaService $quotaService, SecurityCryptoService $crypto)
    {
        $this->authorizeViewer($request);

        $q = trim((string) $request->query('q', ''));
        $perPage = max(5, min(15, (int) $request->query('per_page', 12)));

        if ($q === '') {
            return response()->json([
                'ok' => true,
                'query' => '',
                'is_exact_kk' => false,
                'items' => [],
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'from' => null,
                    'to' => null,
                ],
            ]);
        }

        $paginator = $quotaService->searchCustomers($q, $perPage);
        $digits = preg_replace('/\D+/', '', $q) ?: '';
        $isExactKk = false;

        if (strlen($digits) === 16 && $paginator->total() > 0) {
            $kkHash = $crypto->hash($digits);
            $first = $paginator->first();
            if ($first && ! empty($first->kk_hash) && hash_equals($first->kk_hash, $kkHash)) {
                $isExactKk = true;
            }
        }

        $isExactId = strlen($digits) === 16;

        $items = collect($paginator->items())->map(fn (Customer $c) => [
            'id' => $c->id,
            'nama_lengkap' => $c->nama_lengkap,
            'asal_wilayah' => $c->asal_wilayah,
            'rt_rw_label' => $c->rt_rw_label,
            'nik_masked' => $c->nik_masked ?: '-',
            'kk_masked' => $c->kk_masked ?: '-',
            'quota_url' => route('cek-subsidi.index', $isExactId ? ['customer_id' => $c->id] : ['q' => $q, 'customer_id' => $c->id]),
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'is_exact_kk' => $isExactKk,
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function history(Request $request, SubsidyRule $rule, Customer $customer, SubsidyQuotaService $quotaService)
    {
        $this->authorizeViewer($request);

        $rule->loadMissing('product.unit');
        abort_if(
            ! $rule->product || ! $rule->product->is_subsidi || $rule->product->is_pupuk_subsidi,
            404
        );

        $perPage = max(5, min(30, (int) $request->query('per_page', 10)));
        $paginator = $quotaService->getPurchaseHistory($rule, $customer, $perPage);

        return response()->json([
            'ok' => true,
            'rule' => [
                'id' => $rule->id,
                'name' => $rule->display_name,
                'unit' => $rule->display_unit,
                'scope_label' => $rule->scope_label,
                'limit_summary' => $rule->limit_summary,
            ],
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->nama_lengkap,
                'nik_masked' => $customer->nik_masked ?? '-',
                'kk_masked' => $customer->kk_masked ?? '-',
            ],
            'items' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function rules(Request $request)
    {
        $this->authorizeRuleManager($request);

        $rules = SubsidyRule::query()
            ->with(['product.unit'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $usedProductIds = $rules->pluck('product_id')->all();

        // Hanya produk subsidi aktif non-pupuk (non-subsidi dan pupuk dikecualikan)
        $availableProducts = Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->where('is_subsidi', true)
            ->where('is_pupuk_subsidi', false)
            ->orderBy('nama')
            ->get();

        $productOptions = $availableProducts->map(function (Product $prod) {
            $unitKode = $prod->unit?->kode ?? 'Unit';

            return [
                'code' => (string) $prod->id,
                'name' => "{$prod->nama} — {$prod->sku} ({$unitKode})",
                'subtitle' => 'Subsidi',
            ];
        })->values()->all();

        return view('cek-subsidi.aturan', compact('rules', 'availableProducts', 'productOptions', 'usedProductIds'));
    }

    public function storeRule(Request $request)
    {
        $this->authorizeRuleManager($request);

        $data = $this->validateRule($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $rule = SubsidyRule::create($data);
        $rule->load('product');

        ActivityLogger::log('TAMBAH_ATURAN_SUBSIDI', 'Cek Subsidi', "Menambah aturan kuota subsidi untuk {$rule->display_name} ({$rule->limit_summary})", $request->user(), $request);

        return redirect()->route('cek-subsidi.rules')
            ->with('success', "Aturan kuota untuk {$rule->display_name} berhasil ditambahkan.");
    }

    public function updateRule(Request $request, SubsidyRule $rule)
    {
        $this->authorizeRuleManager($request);

        $data = $this->validateRule($request, $rule);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $rule->update($data);
        $rule->load('product');

        ActivityLogger::log('EDIT_ATURAN_SUBSIDI', 'Cek Subsidi', "Memperbarui aturan kuota subsidi untuk {$rule->display_name} ({$rule->limit_summary})", $request->user(), $request);

        return redirect()->route('cek-subsidi.rules')
            ->with('success', "Aturan kuota untuk {$rule->display_name} berhasil diperbarui.");
    }

    public function toggleRule(Request $request, SubsidyRule $rule)
    {
        $this->authorizeRuleManager($request);

        $rule->update(['is_active' => ! $rule->is_active]);
        $statusText = $rule->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('cek-subsidi.rules')
            ->with('success', "Aturan kuota {$rule->display_name} berhasil {$statusText}.");
    }

    public function destroyRule(Request $request, SubsidyRule $rule)
    {
        $this->authorizeRuleManager($request);

        $name = $rule->display_name;
        $rule->delete();

        ActivityLogger::log('HAPUS_ATURAN_SUBSIDI', 'Cek Subsidi', "Menghapus aturan kuota subsidi {$name}", $request->user(), $request);

        return redirect()->route('cek-subsidi.rules')
            ->with('success', "Aturan kuota {$name} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRule(Request $request, ?SubsidyRule $rule = null): array
    {
        $data = $request->validate([
            'product_id' => [
                'required',
                Rule::exists('products', 'id')->where(fn ($q) => $q
                    ->where('is_subsidi', true)
                    ->where('is_pupuk_subsidi', false)
                ),
                Rule::unique('subsidy_rules', 'product_id')->ignore($rule?->id),
            ],
            'nama_label' => ['nullable', 'string', 'max:120'],
            'satuan_label' => ['nullable', 'string', 'max:40'],
            'scope_mode' => ['required', 'in:nik,kk,kombinasi'],
            'limit_primary_qty' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'limit_primary_period' => ['required', 'in:harian,mingguan,bulanan'],
            'limit_secondary_qty' => ['nullable', 'required_with:limit_secondary_period', 'numeric', 'min:0.01', 'max:100000'],
            'limit_secondary_period' => ['nullable', 'required_with:limit_secondary_qty', 'in:harian,mingguan,bulanan'],
            'external_notice' => ['nullable', 'string', 'max:500'],
            'external_url' => ['nullable', 'url', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'product_id.required' => 'Pilih produk komoditas subsidi terlebih dahulu.',
            'product_id.exists' => 'Produk tidak valid, bukan barang subsidi, atau termasuk pupuk bersubsidi (pupuk dikecualikan dari modul ini).',
            'product_id.unique' => 'Produk tersebut sudah memiliki aturan kuota subsidi.',
            'limit_primary_qty.required' => 'Batas kuota utama wajib diisi.',
            'limit_primary_period.required' => 'Periode reset utama wajib dipilih.',
            'limit_secondary_qty.required_with' => 'Isi jumlah batas lapis kedua jika periode kedua dipilih.',
            'limit_secondary_period.required_with' => 'Pilih periode reset lapis kedua jika jumlah kedua diisi.',
            'external_url.url' => 'Tautan web eksternal harus diawali http:// atau https://.',
        ]);

        if (empty($data['limit_secondary_qty'])) {
            $data['limit_secondary_qty'] = null;
            $data['limit_secondary_period'] = null;
        }

        return $data;
    }

    private function authorizeViewer(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->isManager() || kdkmp_can('penjualan', 'can_view') || kdkmp_can('master', 'can_view')),
            403,
            'Anda tidak memiliki izin mengakses halaman Cek Kuota Subsidi.'
        );
    }

    private function canManageRules(Request $request): bool
    {
        $user = $request->user();

        return (bool) ($user && in_array($user->role_jabatan, ['Manajer', 'Asisten Manajer'], true));
    }

    private function authorizeRuleManager(Request $request): void
    {
        abort_unless(
            $this->canManageRules($request),
            403,
            'Pengelolaan aturan kuota subsidi khusus untuk Manajer dan Asisten Manajer.'
        );
    }
}
