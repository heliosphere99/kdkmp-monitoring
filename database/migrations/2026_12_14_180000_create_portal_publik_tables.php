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
        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'show_on_public_portal')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('show_on_public_portal')->default(false)->after('is_active')->index();
            });
        }

        if (! Schema::hasTable('portal_banners')) {
            Schema::create('portal_banners', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200)->nullable();
                $table->string('subtitle', 300)->nullable();
                $table->string('image_path', 255);
                $table->string('link_url', 500)->nullable();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('status', 20)->default('draft')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_articles')) {
            Schema::create('portal_articles', function (Blueprint $table) {
                $table->id();
                $table->string('title', 220);
                $table->string('slug', 250)->unique();
                $table->string('thumbnail_file_id', 255)->nullable();
                $table->bigInteger('thumbnail_message_id')->nullable();
                $table->string('thumbnail_chat_id', 80)->nullable();
                $table->unsignedBigInteger('thumbnail_size')->default(0);
                $table->text('excerpt')->nullable();
                $table->longText('content')->nullable();
                $table->json('attachments')->nullable();
                $table->unsignedBigInteger('total_attachment_size')->default(0);
                $table->unsignedBigInteger('views_count')->default(0);
                $table->string('status', 20)->default('draft')->index();
                $table->timestamp('published_at')->nullable()->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_infographics')) {
            Schema::create('portal_infographics', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200);
                $table->string('category', 50)->default('panduan_layanan')->index();
                $table->text('description')->nullable();
                $table->string('file_id', 255);
                $table->bigInteger('message_id')->nullable();
                $table->string('chat_id', 80)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('status', 20)->default('draft')->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_downloads')) {
            Schema::create('portal_downloads', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200);
                $table->string('category', 50)->default('formulir')->index();
                $table->text('description')->nullable();
                $table->string('source_type', 30)->default('telegram');
                $table->string('file_id', 255)->nullable();
                $table->bigInteger('message_id')->nullable();
                $table->string('chat_id', 80)->nullable();
                $table->string('file_name', 255)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('external_url', 500)->nullable();
                $table->unsignedBigInteger('download_count')->default(0);
                $table->string('status', 20)->default('draft')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_testimonials')) {
            Schema::create('portal_testimonials', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('role_label', 120)->default('Warga Desa');
                $table->string('quote', 350);
                $table->unsignedTinyInteger('rating')->default(5);
                $table->string('photo_file_id', 255)->nullable();
                $table->bigInteger('photo_message_id')->nullable();
                $table->string('photo_chat_id', 80)->nullable();
                $table->unsignedBigInteger('photo_size')->default(0);
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('status', 20)->default('draft')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_structures')) {
            Schema::create('portal_structures', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('position', 160);
                $table->string('group_type', 30)->default('pengurus')->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('photo_file_id', 255)->nullable();
                $table->bigInteger('photo_message_id')->nullable();
                $table->string('photo_chat_id', 80)->nullable();
                $table->unsignedBigInteger('photo_size')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_faqs')) {
            Schema::create('portal_faqs', function (Blueprint $table) {
                $table->id();
                $table->string('question', 300);
                $table->text('answer');
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('status', 20)->default('draft')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('portal_feedbacks')) {
            Schema::create('portal_feedbacks', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('email', 160);
                $table->string('category', 30)->default('Saran')->index();
                $table->text('message');
                $table->string('ip_address', 64)->nullable();
                $table->boolean('is_read')->default(false)->index();
                $table->timestamp('read_at')->nullable();
                $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('admin_notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            $now = now();

            foreach ($matrix as $role => $modules) {
                $abilities = $modules['portal'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'portal',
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
            DB::table('module_permissions')->where('module_key', 'portal')->delete();
        }

        Schema::dropIfExists('portal_feedbacks');
        Schema::dropIfExists('portal_faqs');
        Schema::dropIfExists('portal_structures');
        Schema::dropIfExists('portal_testimonials');
        Schema::dropIfExists('portal_downloads');
        Schema::dropIfExists('portal_infographics');
        Schema::dropIfExists('portal_articles');
        Schema::dropIfExists('portal_banners');

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'show_on_public_portal')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('show_on_public_portal');
            });
        }
    }
};
