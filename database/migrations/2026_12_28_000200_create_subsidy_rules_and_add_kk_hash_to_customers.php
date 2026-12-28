<?php

use App\Models\Product;
use App\Models\SubsidyRule;
use App\Services\SecurityCryptoService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah kolom kk_hash (indexed) pada customers untuk pencarian No. KK & grup se-KK yang cepat dan aman
        if (Schema::hasTable('customers') && ! Schema::hasColumn('customers', 'kk_hash')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('kk_hash', 64)->nullable()->index()->after('kk_encrypted');
            });
        }

        // Backfill kk_hash dari kk_encrypted secara idempoten
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'kk_hash') && Schema::hasColumn('customers', 'kk_encrypted')) {
            $crypto = app(SecurityCryptoService::class);
            DB::table('customers')
                ->whereNotNull('kk_encrypted')
                ->where(function ($q) {
                    $q->whereNull('kk_hash')->orWhere('kk_hash', '');
                })
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($crypto) {
                    foreach ($rows as $row) {
                        $plainKk = $crypto->decrypt((string) $row->kk_encrypted);
                        if ($plainKk !== null && trim($plainKk) !== '') {
                            $cleanKk = preg_replace('/\D+/', '', $plainKk) ?: trim($plainKk);
                            DB::table('customers')
                                ->where('id', $row->id)
                                ->update(['kk_hash' => $crypto->hash($cleanKk)]);
                        }
                    }
                });
        }

        // 2. Buat tabel master aturan kuota subsidi (tanpa tabel log pembelian baru — murni read-only dari sales/sale_items)
        if (! Schema::hasTable('subsidy_rules')) {
            Schema::create('subsidy_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
                $table->string('nama_label', 120)->nullable();
                $table->string('satuan_label', 40)->nullable();
                $table->enum('scope_mode', ['nik', 'kk', 'kombinasi'])->default('nik');
                $table->decimal('limit_primary_qty', 10, 2)->nullable();
                $table->enum('limit_primary_period', ['harian', 'mingguan', 'bulanan'])->nullable();
                $table->decimal('limit_secondary_qty', 10, 2)->nullable();
                $table->enum('limit_secondary_period', ['harian', 'mingguan', 'bulanan'])->nullable();
                $table->text('external_notice')->nullable();
                $table->string('external_url', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // 3. Seed awal idempoten (cukup 2 komoditas non-pupuk: Gas LPG 3 Kg & Beras SPHP 5 Kg)
        if (Schema::hasTable('subsidy_rules') && Schema::hasTable('products')) {
            $lpg = Product::where('sku', 'AGR-LPG-3KG')->where('is_pupuk_subsidi', false)->first();
            if ($lpg && ! DB::table('subsidy_rules')->where('product_id', $lpg->id)->exists()) {
                DB::table('subsidy_rules')->insert([
                    'product_id' => $lpg->id,
                    'nama_label' => 'Gas LPG 3 Kg Bersubsidi',
                    'satuan_label' => 'tabung',
                    'scope_mode' => 'kk',
                    'limit_primary_qty' => 1,
                    'limit_primary_period' => 'mingguan',
                    'limit_secondary_qty' => 4,
                    'limit_secondary_period' => 'bulanan',
                    'external_notice' => 'Pastikan kuota juga masih tersedia di web MAP/MyPertamina.',
                    'external_url' => 'https://subsiditepatlpg.mypertamina.id/merchant/auth/login',
                    'is_active' => true,
                    'sort_order' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $sphp = Product::where('sku', 'AGR-SPHP-5KG')->where('is_pupuk_subsidi', false)->first();
            if ($sphp && ! DB::table('subsidy_rules')->where('product_id', $sphp->id)->exists()) {
                DB::table('subsidy_rules')->insert([
                    'product_id' => $sphp->id,
                    'nama_label' => 'Beras SPHP Bulog 5 Kg',
                    'satuan_label' => 'pcs',
                    'scope_mode' => 'nik',
                    'limit_primary_qty' => 2,
                    'limit_primary_period' => 'harian',
                    'limit_secondary_qty' => null,
                    'limit_secondary_period' => null,
                    'external_notice' => 'Batas pembelian: 1 KTP maksimal 2 pcs per hari.',
                    'external_url' => null,
                    'is_active' => true,
                    'sort_order' => 2,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subsidy_rules');

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'kk_hash')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropIndex(['kk_hash']);
                $table->dropColumn('kk_hash');
            });
        }
    }
};
