<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notes_accounts')) {
            Schema::table('notes_accounts', function (Blueprint $table) {
                if (! Schema::hasColumn('notes_accounts', 'attachments')) {
                    $table->json('attachments')->nullable()->after('content');
                }
                if (! Schema::hasColumn('notes_accounts', 'total_attachment_size')) {
                    $table->unsignedBigInteger('total_attachment_size')->default(0)->after('attachments');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notes_accounts')) {
            Schema::table('notes_accounts', function (Blueprint $table) {
                if (Schema::hasColumn('notes_accounts', 'total_attachment_size')) {
                    $table->dropColumn('total_attachment_size');
                }
                if (Schema::hasColumn('notes_accounts', 'attachments')) {
                    $table->dropColumn('attachments');
                }
            });
        }
    }
};
