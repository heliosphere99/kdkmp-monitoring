<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_categories')) {
            Schema::create('product_categories', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 80)->unique();
                $table->string('slug', 100)->unique();
                $table->string('keterangan', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'product_category_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('product_category_id')
                    ->nullable()
                    ->after('supplier_id')
                    ->constrained('product_categories')
                    ->nullOnDelete();
            });
        }

        // 1. Seed seluruh kategori standar yang sudah ada sebelumnya
        $now = now();
        $defaults = [
            ['nama' => 'Sembako', 'keterangan' => 'Bahan kebutuhan pokok sehari-hari (beras, minyak, gula, telur, dll.)', 'sort_order' => 1],
            ['nama' => 'Makanan & Minuman', 'keterangan' => 'Produk makanan ringan, minuman kemasan, dan olahan pangan', 'sort_order' => 2],
            ['nama' => 'Pupuk', 'keterangan' => 'Pupuk subsidi maupun non-subsidi serta sarana pertanian', 'sort_order' => 3],
            ['nama' => 'Gas LPG', 'keterangan' => 'Tabung Gas LPG 3 Kg subsidi maupun non-subsidi', 'sort_order' => 4],
            ['nama' => 'Kebutuhan Rumah Tangga', 'keterangan' => 'Sabun, deterjen, perlengkapan kebersihan, dan kebutuhan harian', 'sort_order' => 5],
            ['nama' => 'Lainnya', 'keterangan' => 'Kategori produk umum lainnya', 'sort_order' => 99],
        ];

        // Pastikan semua konstanta Product::CATEGORIES masuk
        foreach (Product::CATEGORIES as $idx => $catName) {
            $already = collect($defaults)->contains(fn ($d) => strtolower($d['nama']) === strtolower($catName));
            if (! $already) {
                $defaults[] = ['nama' => $catName, 'keterangan' => null, 'sort_order' => $idx + 10];
            }
        }

        foreach ($defaults as $item) {
            $exists = DB::table('product_categories')
                ->whereRaw('LOWER(nama) = ?', [strtolower($item['nama'])])
                ->exists();

            if (! $exists) {
                $baseSlug = Str::slug($item['nama']) ?: 'kategori';
                $slug = $baseSlug;
                $c = 2;
                while (DB::table('product_categories')->where('slug', $slug)->exists()) {
                    $slug = $baseSlug.'-'.$c++;
                }

                DB::table('product_categories')->insert([
                    'nama' => $item['nama'],
                    'slug' => $slug,
                    'keterangan' => $item['keterangan'],
                    'is_active' => true,
                    'sort_order' => $item['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Backfill kategori unik yang sudah ada di tabel products & relasikan product_category_id
        if (Schema::hasTable('products')) {
            $distinctNames = DB::table('products')
                ->whereNotNull('kategori')
                ->where('kategori', '!=', '')
                ->distinct()
                ->pluck('kategori');

            $nextOrder = ((int) DB::table('product_categories')->max('sort_order')) + 1;
            foreach ($distinctNames as $rawName) {
                $clean = trim((string) $rawName);
                if ($clean === '') {
                    continue;
                }
                $existing = DB::table('product_categories')
                    ->whereRaw('LOWER(nama) = ?', [strtolower($clean)])
                    ->first();

                if (! $existing) {
                    $baseSlug = Str::slug($clean) ?: 'kategori';
                    $slug = $baseSlug;
                    $c = 2;
                    while (DB::table('product_categories')->where('slug', $slug)->exists()) {
                        $slug = $baseSlug.'-'.$c++;
                    }
                    $catId = DB::table('product_categories')->insertGetId([
                        'nama' => $clean,
                        'slug' => $slug,
                        'keterangan' => 'Kategori hasil migrasi data produk eksisting',
                        'is_active' => true,
                        'sort_order' => $nextOrder++,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $catId = $existing->id;
                }

                DB::table('products')
                    ->where('kategori', $rawName)
                    ->whereNull('product_category_id')
                    ->update(['product_category_id' => $catId]);
            }

            // Sinkronkan juga produk yang kategori-nya null
            $fallbackCat = DB::table('product_categories')->where('nama', 'Sembako')->first();
            if ($fallbackCat) {
                DB::table('products')
                    ->where(function ($q) {
                        $q->whereNull('kategori')->orWhere('kategori', '');
                    })
                    ->update([
                        'kategori' => $fallbackCat->nama,
                        'product_category_id' => $fallbackCat->id,
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'product_category_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropConstrainedForeignId('product_category_id');
            });
        }

        Schema::dropIfExists('product_categories');
    }
};
