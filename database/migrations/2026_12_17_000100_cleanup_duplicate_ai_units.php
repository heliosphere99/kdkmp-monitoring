<?php

use App\Models\Unit;
use App\Services\GeminiParserService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('units') || ! Schema::hasTable('products')) {
            return;
        }

        DB::transaction(function () {
            $units = Unit::query()->orderBy('id')->get();

            foreach ($units as $unit) {
                $kodeUpper = strtoupper(trim((string) $unit->kode));
                $isAutoAi = str_contains(strtolower((string) $unit->keterangan), 'dibuat otomatis dari hasil scan ai');

                $isDoubledCode = false;
                if (strlen($kodeUpper) >= 4 && strlen($kodeUpper) % 2 === 0) {
                    $half = substr($kodeUpper, 0, intdiv(strlen($kodeUpper), 2));
                    $isDoubledCode = ($half === substr($kodeUpper, intdiv(strlen($kodeUpper), 2)));
                }

                $isKnownAliasDup = in_array($kodeUpper, ['KGKG', 'PCSPCS', 'SAKSAK', 'TBGTBG', 'BTLBTL', 'DUSDUS', 'LTRLTR', 'PCKPCK', 'KRG'], true);

                if (! $isAutoAi && ! $isDoubledCode && ! $isKnownAliasDup) {
                    continue;
                }

                // Cari satuan induk selain dirinya sendiri (utamakan match berdasar kode, lalu nama)
                $parent = GeminiParserService::resolveCanonicalUnit((string) $unit->kode, (int) $unit->id)
                    ?? GeminiParserService::resolveCanonicalUnit((string) $unit->nama, (int) $unit->id);

                if (! $parent || (int) $parent->id === (int) $unit->id) {
                    continue;
                }

                // Pindahkan relasi produk dari satuan duplikat ke satuan induk lalu hapus duplikat
                DB::table('products')
                    ->where('unit_id', $unit->id)
                    ->update(['unit_id' => $parent->id]);

                $unit->delete();
            }
        });
    }

    public function down(): void
    {
        // Pembersihan satuan duplikat bersifat satu arah (tidak mengembalikan data duplikat)
    }
};
