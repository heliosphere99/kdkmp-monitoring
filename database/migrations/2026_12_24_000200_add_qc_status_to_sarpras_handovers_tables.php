<?php

use App\Models\WaTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sarpras_handovers')) {
            Schema::table('sarpras_handovers', function (Blueprint $table) {
                if (! Schema::hasColumn('sarpras_handovers', 'status_qc')) {
                    $table->enum('status_qc', ['belum_qc', 'sudah_qc'])
                        ->default('belum_qc')
                        ->after('keterangan')
                        ->index();
                }
                if (! Schema::hasColumn('sarpras_handovers', 'tanggal_qc')) {
                    $table->timestamp('tanggal_qc')
                        ->nullable()
                        ->after('status_qc');
                }
                if (! Schema::hasColumn('sarpras_handovers', 'nama_pemeriksa_qc')) {
                    $table->string('nama_pemeriksa_qc', 140)
                        ->nullable()
                        ->after('tanggal_qc');
                }
            });
        }

        if (Schema::hasTable('sarpras_handover_items') && Schema::hasColumn('sarpras_handover_items', 'kondisi')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE `sarpras_handover_items` MODIFY COLUMN `kondisi` ENUM('belum_qc', 'baik', 'rusak_ringan', 'rusak_berat', 'kurang_tidak_lengkap') NOT NULL DEFAULT 'belum_qc'");
            } else {
                Schema::table('sarpras_handover_items', function (Blueprint $table) {
                    $table->enum('kondisi', ['belum_qc', 'baik', 'rusak_ringan', 'rusak_berat', 'kurang_tidak_lengkap'])
                        ->default('belum_qc')
                        ->change();
                });
            }
        }

        if (Schema::hasTable('wa_templates')) {
            $tpl = WaTemplate::where('kode', 'penerimaan-sarpras-link-publik')->first();
            if ($tpl && ! str_contains((string) $tpl->isi_template, '{STATUS_QC}')) {
                $updated = str_replace(
                    "Jenis Aktivitas: {JENIS_AKTIVITAS}\n",
                    "Jenis Aktivitas: {JENIS_AKTIVITAS}\nStatus QC: {STATUS_QC}\n",
                    (string) $tpl->isi_template
                );
                if ($updated !== (string) $tpl->isi_template) {
                    $tpl->forceFill(['isi_template' => $updated])->save();
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sarpras_handover_items') && Schema::hasColumn('sarpras_handover_items', 'kondisi')) {
            DB::table('sarpras_handover_items')
                ->where('kondisi', 'belum_qc')
                ->update(['kondisi' => 'baik']);

            $driver = DB::getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE `sarpras_handover_items` MODIFY COLUMN `kondisi` ENUM('baik', 'rusak_ringan', 'rusak_berat', 'kurang_tidak_lengkap') NOT NULL DEFAULT 'baik'");
            } else {
                Schema::table('sarpras_handover_items', function (Blueprint $table) {
                    $table->enum('kondisi', ['baik', 'rusak_ringan', 'rusak_berat', 'kurang_tidak_lengkap'])
                        ->default('baik')
                        ->change();
                });
            }
        }

        if (Schema::hasTable('sarpras_handovers')) {
            Schema::table('sarpras_handovers', function (Blueprint $table) {
                $drop = [];
                if (Schema::hasColumn('sarpras_handovers', 'status_qc')) {
                    $drop[] = 'status_qc';
                }
                if (Schema::hasColumn('sarpras_handovers', 'tanggal_qc')) {
                    $drop[] = 'tanggal_qc';
                }
                if (Schema::hasColumn('sarpras_handovers', 'nama_pemeriksa_qc')) {
                    $drop[] = 'nama_pemeriksa_qc';
                }
                if ($drop !== []) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};
