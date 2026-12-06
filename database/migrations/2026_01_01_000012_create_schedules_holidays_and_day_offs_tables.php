<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week')->unique(); // 1=Senin .. 7=Minggu (ISO-8601)
            $table->string('day_name', 20);
            $table->boolean('is_open')->default(true);
            $table->string('open_time', 5)->default('08:00');
            $table->string('close_time', 5)->default('17:00');
            $table->string('notes', 160)->nullable();
            $table->timestamps();
        });

        Schema::create('store_holidays', function (Blueprint $table) {
            $table->id();
            $table->string('nama_libur', 160);
            $table->date('tanggal_mulai')->index();
            $table->date('tanggal_selesai')->index();
            $table->boolean('disable_absensi')->default(true);
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_day_offs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipe', 20)->default('mingguan'); // mingguan, tanggal
            $table->unsignedTinyInteger('hari_ke')->nullable(); // 1..7 jika mingguan
            $table->date('tanggal_mulai')->nullable()->index();
            $table->date('tanggal_selesai')->nullable()->index();
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('store_schedule_id')->nullable()->after('employee_id')->constrained('store_schedules')->nullOnDelete();
            $table->foreignId('employee_day_off_id')->nullable()->after('store_schedule_id')->constrained('employee_day_offs')->nullOnDelete();
            $table->string('status_jadwal', 60)->default('Sesuai Jadwal')->after('status_ketepatan');
        });

        // Seed 7 hari jadwal buka default sesuai jam kerja gerai
        $days = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
        $now = now();
        foreach ($days as $num => $name) {
            DB::table('store_schedules')->insert([
                'day_of_week' => $num,
                'day_name' => $name,
                'is_open' => true,
                'open_time' => '08:00',
                'close_time' => '17:00',
                'notes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_day_off_id');
            $table->dropConstrainedForeignId('store_schedule_id');
            $table->dropColumn('status_jadwal');
        });

        Schema::dropIfExists('employee_day_offs');
        Schema::dropIfExists('store_holidays');
        Schema::dropIfExists('store_schedules');
    }
};
