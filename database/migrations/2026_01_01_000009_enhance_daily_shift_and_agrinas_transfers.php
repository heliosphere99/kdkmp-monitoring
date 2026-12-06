<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shift_reconciliations', function (Blueprint $table) {
            $table->string('status', 20)->default('closed')->after('user_id');
            $table->dateTime('opened_at')->nullable()->after('status');
            $table->foreignId('opened_by')->nullable()->after('opened_at')->constrained('users')->nullOnDelete();
            $table->decimal('total_agrinas', 15, 2)->default(0)->after('total_non_tunai_sistem');
            $table->decimal('total_umkm', 15, 2)->default(0)->after('total_agrinas');
            $table->decimal('total_hpp', 15, 2)->default(0)->after('total_umkm');
            $table->decimal('total_keuntungan', 15, 2)->default(0)->after('total_hpp');
            $table->json('rincian_pembayaran')->nullable()->after('total_keuntungan');
            $table->dateTime('closed_at')->nullable()->change();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('shift_reconciliation_id')->nullable()->after('shift_reconciled')->constrained('shift_reconciliations')->nullOnDelete();
        });

        Schema::table('agrinas_transfers', function (Blueprint $table) {
            $table->foreignId('shift_reconciliation_id')->nullable()->after('id')->constrained('shift_reconciliations')->nullOnDelete();
            $table->date('tanggal_shift')->nullable()->after('shift_reconciliation_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('agrinas_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_reconciliation_id');
            $table->dropColumn('tanggal_shift');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_reconciliation_id');
        });

        Schema::table('shift_reconciliations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('opened_by');
            $table->dropColumn([
                'status',
                'opened_at',
                'total_agrinas',
                'total_umkm',
                'total_hpp',
                'total_keuntungan',
                'rincian_pembayaran',
            ]);
        });
    }
};
