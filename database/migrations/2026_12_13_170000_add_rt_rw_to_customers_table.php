<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'rt')) {
                $table->string('rt', 3)->nullable()->after('asal_wilayah')->index();
            }
            if (! Schema::hasColumn('customers', 'rw')) {
                $table->string('rw', 3)->nullable()->after('rt')->index();
            }
        });

        // Backfill otomatis RT & RW 3 digit (standar Dukcapil) dari alamat_singkat yang sudah tersimpan
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'rt') && Schema::hasColumn('customers', 'rw')) {
            DB::table('customers')
                ->select(['id', 'rt', 'rw', 'alamat_singkat'])
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $rtCurrent = Customer::normalizeRtRw($row->rt);
                        $rwCurrent = Customer::normalizeRtRw($row->rw);
                        $alamat = (string) ($row->alamat_singkat ?? '');

                        [$parsedRt, $parsedRw, $cleanAlamat] = Customer::extractRtRwFromText($alamat);
                        $finalRt = $rtCurrent ?? $parsedRt;
                        $finalRw = $rwCurrent ?? $parsedRw;

                        if ($finalRt !== $row->rt || $finalRw !== $row->rw || ($parsedRt !== null || $parsedRw !== null)) {
                            DB::table('customers')
                                ->where('id', $row->id)
                                ->update([
                                    'rt' => $finalRt,
                                    'rw' => $finalRw,
                                    'alamat_singkat' => $cleanAlamat !== '' ? $cleanAlamat : ($row->alamat_singkat ?: null),
                                ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            foreach (['rt', 'rw'] as $col) {
                if (Schema::hasColumn('customers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
