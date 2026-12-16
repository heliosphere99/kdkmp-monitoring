<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales') || Schema::hasColumn('sales', 'agrina_invoice_number')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->string('agrina_invoice_number', 100)->nullable()->index()->after('no_nota');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales') || ! Schema::hasColumn('sales', 'agrina_invoice_number')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['agrina_invoice_number']);
            $table->dropColumn('agrina_invoice_number');
        });
    }
};
