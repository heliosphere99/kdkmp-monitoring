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
        if (! Schema::hasTable('notes_accounts')) {
            Schema::create('notes_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20)->default('catatan')->index();
                $table->string('title', 200)->index();
                $table->text('short_description')->nullable();
                $table->string('username', 200)->nullable();
                $table->text('password')->nullable();
                $table->longText('content')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            $now = now();

            foreach ($matrix as $role => $modules) {
                $abilities = $modules['catatan_akun'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'catatan_akun',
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
            DB::table('module_permissions')->where('module_key', 'catatan_akun')->delete();
        }

        Schema::dropIfExists('notes_accounts');
    }
};
