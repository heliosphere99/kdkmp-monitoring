<?php

use App\Services\AccessControlService;
use Database\Seeders\UmkmSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('umkm_classifications')) {
            Schema::create('umkm_classifications', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkm_partnership_types')) {
            Schema::create('umkm_partnership_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkm_challenges')) {
            Schema::create('umkm_challenges', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkms')) {
            Schema::create('umkms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('business_name', 180)->index();
                $table->string('owner_name', 160)->index();
                $table->string('nik', 16)->nullable()->index();
                $table->string('whatsapp', 20)->nullable();
                $table->foreignId('classification_id')->constrained('umkm_classifications')->restrictOnDelete();
                $table->foreignId('partnership_type_id')->nullable()->constrained('umkm_partnership_types')->nullOnDelete();
                $table->foreignId('challenge_id')->nullable()->constrained('umkm_challenges')->nullOnDelete();
                $table->text('main_products');
                $table->string('production_capacity', 160)->nullable();
                $table->unsignedSmallInteger('established_year')->nullable();
                $table->unsignedInteger('employees_count')->default(1);
                $table->string('province_code', 20)->nullable();
                $table->string('province_name', 120)->nullable();
                $table->string('regency_code', 20)->nullable();
                $table->string('regency_name', 120)->nullable();
                $table->string('district_code', 20)->nullable();
                $table->string('district_name', 120)->nullable();
                $table->string('village_code', 20)->nullable();
                $table->string('village_name', 120)->nullable();
                $table->text('address_detail');
                $table->string('maps_url', 500)->nullable();
                $table->string('nib_status', 20)->default('belum')->index();
                $table->string('nib_number', 60)->nullable();
                $table->string('halal_status', 20)->default('belum')->index();
                $table->string('halal_number', 60)->nullable();
                $table->string('pirt_bpom_status', 20)->default('belum')->index();
                $table->string('pirt_bpom_number', 60)->nullable();
                $table->boolean('has_npwp')->default(false);
                $table->json('photos')->nullable();
                $table->unsignedBigInteger('total_photo_size')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        UmkmSeeder::seedDefaults();

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            $now = now();

            foreach ($matrix as $role => $modules) {
                $abilities = $modules['umkm'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'umkm',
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
            DB::table('module_permissions')->where('module_key', 'umkm')->delete();
        }

        Schema::dropIfExists('umkms');
        Schema::dropIfExists('umkm_challenges');
        Schema::dropIfExists('umkm_partnership_types');
        Schema::dropIfExists('umkm_classifications');
    }
};
