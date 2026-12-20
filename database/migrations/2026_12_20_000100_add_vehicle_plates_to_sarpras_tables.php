<?php

use App\Models\SarprasAsset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sarpras_assets') && ! Schema::hasColumn('sarpras_assets', 'plat_nomor_list')) {
            Schema::table('sarpras_assets', function (Blueprint $table) {
                $table->json('plat_nomor_list')->nullable()->after('nomor_seri_atau_plat');
            });
        }

        if (Schema::hasTable('sarpras_fuel_logs') && ! Schema::hasColumn('sarpras_fuel_logs', 'plat_nomor')) {
            Schema::table('sarpras_fuel_logs', function (Blueprint $table) {
                $table->string('plat_nomor', 30)->nullable()->after('asset_id')->index();
            });
        }

        // Backfill idempoten untuk aset kendaraan lama (is_vehicle = true)
        if (Schema::hasTable('sarpras_assets') && Schema::hasTable('sarpras_categories') && Schema::hasColumn('sarpras_assets', 'plat_nomor_list')) {
            $vehicleCatIds = DB::table('sarpras_categories')
                ->where('is_vehicle', true)
                ->pluck('id')
                ->all();

            if ($vehicleCatIds !== []) {
                $vehicleAssets = DB::table('sarpras_assets')
                    ->whereIn('category_id', $vehicleCatIds)
                    ->whereNull('plat_nomor_list')
                    ->whereNotNull('nomor_seri_atau_plat')
                    ->where('nomor_seri_atau_plat', '!=', '')
                    ->get(['id', 'nomor_seri_atau_plat']);

                foreach ($vehicleAssets as $va) {
                    $normalized = SarprasAsset::normalizePlate((string) $va->nomor_seri_atau_plat);
                    if ($normalized !== '') {
                        DB::table('sarpras_assets')
                            ->where('id', $va->id)
                            ->update([
                                'plat_nomor_list' => json_encode([$normalized]),
                            ]);
                    }
                }
            }
        }

        // Backfill snapshot plat_nomor pada log BBM lama yang belum terisi
        if (Schema::hasTable('sarpras_fuel_logs') && Schema::hasColumn('sarpras_fuel_logs', 'plat_nomor')) {
            $logs = DB::table('sarpras_fuel_logs')
                ->whereNull('plat_nomor')
                ->get(['id', 'asset_id']);

            if ($logs->isNotEmpty()) {
                $assetPlates = DB::table('sarpras_assets')
                    ->whereIn('id', $logs->pluck('asset_id')->unique()->all())
                    ->get(['id', 'plat_nomor_list', 'nomor_seri_atau_plat'])
                    ->keyBy('id');

                foreach ($logs as $log) {
                    $asset = $assetPlates->get($log->asset_id);
                    if (! $asset) {
                        continue;
                    }
                    $list = $asset->plat_nomor_list ? json_decode((string) $asset->plat_nomor_list, true) : null;
                    $plate = null;
                    if (is_array($list) && ! empty($list[0])) {
                        $plate = (string) $list[0];
                    } elseif (! empty($asset->nomor_seri_atau_plat)) {
                        $plate = SarprasAsset::normalizePlate((string) $asset->nomor_seri_atau_plat);
                    }
                    if ($plate) {
                        DB::table('sarpras_fuel_logs')
                            ->where('id', $log->id)
                            ->update(['plat_nomor' => mb_substr($plate, 0, 30)]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sarpras_fuel_logs') && Schema::hasColumn('sarpras_fuel_logs', 'plat_nomor')) {
            Schema::table('sarpras_fuel_logs', function (Blueprint $table) {
                $table->dropIndex(['plat_nomor']);
                $table->dropColumn('plat_nomor');
            });
        }

        if (Schema::hasTable('sarpras_assets') && Schema::hasColumn('sarpras_assets', 'plat_nomor_list')) {
            Schema::table('sarpras_assets', function (Blueprint $table) {
                $table->dropColumn('plat_nomor_list');
            });
        }
    }
};
