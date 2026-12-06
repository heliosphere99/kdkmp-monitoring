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
        if (! Schema::hasTable('letters')) {
            Schema::create('letters', function (Blueprint $table) {
                $table->id();
                $table->string('type', 16)->default('masuk')->index();
                $table->string('agenda_number', 50)->unique();
                $table->string('letter_number', 120);
                $table->date('letter_date');
                $table->date('received_or_sent_date')->nullable();
                $table->string('sender_or_recipient', 200);
                $table->string('subject', 255);
                $table->string('category', 60)->default('Biasa');
                $table->string('follow_up_status', 60)->nullable();
                $table->text('disposition_notes')->nullable();
                $table->json('attachments')->nullable();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['type', 'letter_date'], 'letters_type_date_idx');
            });
        }

        if (Schema::hasTable('module_permissions')) {
            $now = now();
            $matrix = AccessControlService::defaultRoleMatrix();
            foreach ($matrix as $role => $modules) {
                $abilities = $modules['surat'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'surat',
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
            DB::table('module_permissions')->where('module_key', 'surat')->delete();
        }
        Schema::dropIfExists('letters');
    }
};
