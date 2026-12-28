<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('umkms')) {
            Schema::table('umkms', function (Blueprint $table) {
                if (! Schema::hasColumn('umkms', 'verification_status')) {
                    $table->string('verification_status', 20)->default('approved')->index()->after('is_active');
                }
                if (! Schema::hasColumn('umkms', 'submitted_via_token')) {
                    $table->string('submitted_via_token', 64)->nullable()->index()->after('verification_status');
                }
                if (! Schema::hasColumn('umkms', 'verified_by')) {
                    $table->foreignId('verified_by')->nullable()->after('submitted_via_token')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('umkms', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable()->after('verified_by');
                }
            });
        }

        if (! Schema::hasTable('umkm_invite_links')) {
            Schema::create('umkm_invite_links', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->string('label', 120)->nullable();
                $table->unsignedSmallInteger('duration_days')->default(7);
                $table->timestamp('expires_at')->nullable()->index();
                $table->unsignedInteger('max_submissions')->nullable();
                $table->unsignedInteger('submissions_count')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('umkm_invite_links');

        if (Schema::hasTable('umkms')) {
            Schema::table('umkms', function (Blueprint $table) {
                if (Schema::hasColumn('umkms', 'verified_by')) {
                    $table->dropConstrainedForeignId('verified_by');
                }
                $dropCols = array_values(array_filter([
                    Schema::hasColumn('umkms', 'verification_status') ? 'verification_status' : null,
                    Schema::hasColumn('umkms', 'submitted_via_token') ? 'submitted_via_token' : null,
                    Schema::hasColumn('umkms', 'verified_at') ? 'verified_at' : null,
                ]));
                if (! empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
