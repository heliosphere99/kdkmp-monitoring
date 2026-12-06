<?php

use App\Services\AccessControlService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('module_permissions')) {
            return;
        }

        $matrix = AccessControlService::defaultRoleMatrix();
        $now = now();

        foreach ($matrix as $role => $modules) {
            $abilities = $modules['kop_surat'] ?? [false, false, false, false, false];
            DB::table('module_permissions')->updateOrInsert(
                [
                    'scope_type' => 'role',
                    'scope_value' => $role,
                    'module_key' => 'kop_surat',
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

    public function down(): void
    {
        if (Schema::hasTable('module_permissions')) {
            DB::table('module_permissions')->where('module_key', 'kop_surat')->delete();
        }
    }
};
