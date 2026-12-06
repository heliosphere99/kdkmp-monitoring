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
        if (! Schema::hasTable('tiktok_contents')) {
            Schema::create('tiktok_contents', function (Blueprint $table) {
                $table->id();
                $table->string('video_id', 80)->unique();
                $table->text('tiktok_url');
                $table->text('title')->nullable();
                $table->text('cover_url')->nullable();
                $table->unsignedInteger('duration')->default(0);
                $table->timestamp('published_at')->nullable()->index();
                $table->string('author_id', 80)->nullable();
                $table->string('author_unique_id', 120)->nullable();
                $table->string('author_nickname', 160)->nullable();
                $table->text('author_avatar')->nullable();
                $table->string('music_title', 255)->nullable();
                $table->string('music_author', 160)->nullable();
                $table->json('tags')->nullable();
                $table->unsignedBigInteger('play_count')->default(0);
                $table->unsignedBigInteger('digg_count')->default(0);
                $table->unsignedBigInteger('comment_count')->default(0);
                $table->unsignedBigInteger('share_count')->default(0);
                $table->unsignedBigInteger('collect_count')->default(0);
                $table->unsignedBigInteger('download_count')->default(0);
                $table->json('previous_metrics')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('module_permissions')) {
            $now = now();
            $matrix = AccessControlService::defaultRoleMatrix();
            foreach ($matrix as $role => $modules) {
                $abilities = $modules['analisis_tiktok'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'analisis_tiktok',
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
            DB::table('module_permissions')->where('module_key', 'analisis_tiktok')->delete();
        }
        Schema::dropIfExists('tiktok_contents');
    }
};
