<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'external_app_source')) {
                $table->string('external_app_source', 80)->nullable()->after('catatan');
            }
            if (! Schema::hasColumn('sales', 'external_ref_number')) {
                $table->string('external_ref_number', 120)->nullable()->after('external_app_source');
            }
            if (! Schema::hasColumn('sales', 'proof_files')) {
                $table->json('proof_files')->nullable()->after('external_ref_number');
            }
            if (! Schema::hasColumn('sales', 'total_proof_size')) {
                $table->unsignedBigInteger('total_proof_size')->default(0)->after('proof_files');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn([
                'external_app_source',
                'external_ref_number',
                'proof_files',
                'total_proof_size',
            ]);
        });
    }
};
