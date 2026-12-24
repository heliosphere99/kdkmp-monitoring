<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('returns') && ! Schema::hasColumn('returns', 'qty_dialihkan_jual')) {
            Schema::table('returns', function (Blueprint $table) {
                $table->decimal('qty_dialihkan_jual', 15, 2)
                    ->default(0)
                    ->after('qty');
            });
        }

        if (! Schema::hasTable('qc_retur_to_sale_logs')) {
            Schema::create('qc_retur_to_sale_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('retur_id')->constrained('returns')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('stock_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
                $table->decimal('qty', 15, 2);
                $table->decimal('hpp_satuan', 15, 2)->default(0);
                $table->decimal('harga_jual_pos', 15, 2)->default(0);
                $table->text('alasan');
                $table->enum('status', ['aktif', 'dibatalkan'])->default('aktif')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancel_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['retur_id', 'status']);
                $table->index(['product_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_retur_to_sale_logs');

        if (Schema::hasTable('returns') && Schema::hasColumn('returns', 'qty_dialihkan_jual')) {
            Schema::table('returns', function (Blueprint $table) {
                $table->dropColumn('qty_dialihkan_jual');
            });
        }
    }
};
