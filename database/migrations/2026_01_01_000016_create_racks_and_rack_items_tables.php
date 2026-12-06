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
        if (! Schema::hasTable('racks')) {
            Schema::create('racks', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->boolean('has_side_a')->default(false);
                $table->boolean('has_side_b')->default(false);
                $table->unsignedTinyInteger('levels')->default(4);
                $table->text('location_detail')->nullable();
                $table->string('photo_path')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('rack_items')) {
            Schema::create('rack_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rack_id')->constrained('racks')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('side', 1)->default('A');
                $table->unsignedTinyInteger('level_number')->default(1);
                $table->integer('sort_order')->default(0);
                $table->string('notes')->nullable();
                $table->timestamps();

                $table->index(['rack_id', 'side', 'level_number', 'sort_order'], 'rack_items_position_idx');
            });
        }

        $now = now();

        if (Schema::hasTable('app_settings')) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => 'enable_rack_module'],
                [
                    'value' => '1',
                    'type' => 'text',
                    'group' => 'sistem',
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            foreach ($matrix as $role => $modules) {
                $abilities = $modules['rak'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'rak',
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
            DB::table('module_permissions')->where('module_key', 'rak')->delete();
        }
        if (Schema::hasTable('app_settings')) {
            DB::table('app_settings')->where('key', 'enable_rack_module')->delete();
        }
        Schema::dropIfExists('rack_items');
        Schema::dropIfExists('racks');
    }
};
