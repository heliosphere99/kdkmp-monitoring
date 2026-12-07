<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_books', function (Blueprint $table) {
            $table->id();
            $table->date('visit_date');
            $table->time('visit_time');
            $table->string('guest_name', 160);
            $table->string('institution', 200)->nullable();
            $table->string('position', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('purpose');
            $table->string('host_received_by', 160)->nullable();
            $table->text('notes')->nullable();
            $table->json('photos')->nullable();
            $table->unsignedBigInteger('total_photo_size')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();

            $table->index(['visit_date', 'visit_time']);
            $table->index('guest_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_books');
    }
};
