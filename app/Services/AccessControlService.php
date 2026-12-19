<?php

namespace App\Services;

use App\Models\ModulePermission;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AccessControlService
{
    public function can(?User $user, string $moduleKey, string $ability = 'can_view'): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        if ($user->isManager()) {
            return true;
        }

        try {
            if (! Schema::hasTable('module_permissions')) {
                return false;
            }

            $userOverride = ModulePermission::query()
                ->where('scope_type', 'user')
                ->where('scope_value', (string) $user->id)
                ->where('module_key', $moduleKey)
                ->first();

            if ($userOverride) {
                return (bool) $userOverride->{$ability};
            }

            $rolePerm = ModulePermission::query()
                ->where('scope_type', 'role')
                ->where('scope_value', $user->role_jabatan)
                ->where('module_key', $moduleKey)
                ->first();

            return $rolePerm ? (bool) $rolePerm->{$ability} : false;
        } catch (Throwable) {
            return false;
        }
    }

    public function getVisibleModules(?User $user): array
    {
        if (! $user) {
            return [];
        }

        if ($user->isManager()) {
            return array_keys(ModulePermission::MODULES);
        }

        $visible = [];
        foreach (array_keys(ModulePermission::MODULES) as $moduleKey) {
            if ($this->can($user, $moduleKey, 'can_view')) {
                $visible[] = $moduleKey;
            }
        }

        return $visible;
    }

    public static function defaultRoleMatrix(): array
    {
        $all = array_keys(ModulePermission::MODULES);
        $matrix = [];

        foreach ($all as $mod) {
            $matrix['Manajer'][$mod] = [true, true, true, true, true];
            $matrix['Asisten Manajer'][$mod] = [
                $mod !== 'pengaturan',
                $mod !== 'pengaturan',
                $mod !== 'pengaturan',
                false,
                true,
            ];
        }

        // Kasir
        foreach ($all as $mod) {
            $isKasir = in_array($mod, ['dashboard', 'absensi', 'master', 'rak', 'riwayat_barang', 'kalender', 'penjualan', 'operasional', 'sarpras', 'umkm', 'surat', 'kop_surat', 'laporan', 'laporan_eksternal', 'analisis_tiktok'], true);
            $canWrite = in_array($mod, ['absensi', 'penjualan', 'operasional', 'sarpras'], true);
            $canExport = in_array($mod, ['kop_surat', 'laporan', 'rak', 'riwayat_barang', 'surat', 'analisis_tiktok', 'umkm'], true);
            $matrix['Kasir'][$mod] = [$isKasir, $canWrite, in_array($mod, ['penjualan', 'sarpras'], true), false, $canExport];
        }

        // Pramuniaga
        foreach ($all as $mod) {
            $isPram = in_array($mod, ['dashboard', 'absensi', 'master', 'rak', 'stb', 'qc_gudang', 'riwayat_barang', 'kalender', 'penjualan', 'sarpras', 'umkm', 'surat', 'kop_surat', 'laporan_eksternal', 'analisis_tiktok'], true);
            $canWrite = in_array($mod, ['absensi', 'rak', 'stb', 'qc_gudang', 'penjualan', 'sarpras', 'umkm'], true);
            $matrix['Pramuniaga'][$mod] = [$isPram, $canWrite, in_array($mod, ['rak', 'stb', 'qc_gudang', 'sarpras', 'umkm'], true), false, in_array($mod, ['kop_surat', 'rak', 'riwayat_barang', 'surat', 'analisis_tiktok', 'umkm'], true)];
        }

        // Supir, Keamanan, Kebersihan
        foreach (['Supir', 'Keamanan', 'Kebersihan'] as $role) {
            foreach ($all as $mod) {
                $isBasic = in_array($mod, ['dashboard', 'absensi', 'kalender'], true) || ($role === 'Supir' && in_array($mod, ['stb', 'sarpras'], true));
                $canCreate = $mod === 'absensi' || ($role === 'Supir' && $mod === 'sarpras');
                $matrix[$role][$mod] = [$isBasic, $canCreate, false, false, false];
            }
        }

        return $matrix;
    }
}
