<?php

use App\Services\AccessControlService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('movement_type', 40)->index(); // transfer_etalase, stok_awal_master, koreksi_master
                $table->string('direction', 20)->index(); // in, out, internal
                $table->string('location', 30)->nullable(); // gudang, etalase, gudang_ke_etalase
                $table->decimal('qty', 15, 2)->default(0);
                $table->decimal('qty_before_gudang', 15, 2)->nullable();
                $table->decimal('qty_after_gudang', 15, 2)->nullable();
                $table->decimal('qty_before_jual', 15, 2)->nullable();
                $table->decimal('qty_after_jual', 15, 2)->nullable();
                $table->string('reference_number', 80)->nullable();
                $table->text('description')->nullable();
                $table->dateTime('occurred_at')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            $now = now();

            foreach ($matrix as $role => $modules) {
                $abilities = $modules['riwayat_barang'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'riwayat_barang',
                    ],
                    [
                        'can_view' => (bool) ($abilities[0] ?? false),
                        'can_create' => (bool) ($abilities[1] ?? false),
                        'can_edit' => (bool) ($abilities[2] ?? false),
                        'can_delete' => (bool) ($abilities[3] ?? false),
                        'can_export' => (bool) ($abilities[4] ?? false),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('module_permissions')) {
            DB::table('module_permissions')->where('module_key', 'riwayat_barang')->delete();
        }

        Schema::dropIfExists('stock_movements');
    }
};
