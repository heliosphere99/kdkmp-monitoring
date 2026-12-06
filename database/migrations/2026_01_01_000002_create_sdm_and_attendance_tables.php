<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('no_pegawai', 50)->unique();
            $table->string('jabatan', 50);
            $table->boolean('is_active')->default(true);
            $table->date('tanggal_mulai_kerja')->nullable();

            $table->text('nik_encrypted')->nullable();
            $table->string('nik_hash', 64)->nullable()->index();
            $table->string('nik_masked', 32)->nullable();

            $table->string('nama_lengkap');
            $table->string('jenis_kelamin', 20)->default('Laki-laki');
            $table->string('agama', 30)->default('Islam');
            $table->string('no_whatsapp', 30)->nullable();
            $table->string('email')->nullable();

            $table->string('tempat_lahir_kode', 30)->nullable();
            $table->string('tempat_lahir_nama')->nullable();
            $table->date('tanggal_lahir')->nullable();

            $table->string('ktp_provinsi_kode', 30)->nullable();
            $table->string('ktp_provinsi_nama')->nullable();
            $table->string('ktp_kabupaten_kode', 30)->nullable();
            $table->string('ktp_kabupaten_nama')->nullable();
            $table->string('ktp_kecamatan_kode', 30)->nullable();
            $table->string('ktp_kecamatan_nama')->nullable();
            $table->string('ktp_kelurahan_kode', 30)->nullable();
            $table->string('ktp_kelurahan_nama')->nullable();
            $table->text('ktp_alamat_detail')->nullable();

            $table->boolean('domisili_sama_ktp')->default(true);
            $table->string('domisili_provinsi_kode', 30)->nullable();
            $table->string('domisili_provinsi_nama')->nullable();
            $table->string('domisili_kabupaten_kode', 30)->nullable();
            $table->string('domisili_kabupaten_nama')->nullable();
            $table->string('domisili_kecamatan_kode', 30)->nullable();
            $table->string('domisili_kecamatan_nama')->nullable();
            $table->string('domisili_kelurahan_kode', 30)->nullable();
            $table->string('domisili_kelurahan_nama')->nullable();
            $table->text('domisili_alamat_detail')->nullable();

            $table->json('foto_ktp')->nullable();
            $table->json('pas_foto')->nullable();
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('tanggal')->index();
            $table->string('tipe', 20); // masuk, pulang
            $table->dateTime('waktu_absen');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 8, 2)->nullable();
            $table->decimal('distance_meters', 10, 2)->nullable();
            $table->string('status_area', 40)->default('Dalam Area Gerai');
            $table->string('status_ketepatan', 40)->default('Tepat Waktu');
            $table->json('foto_selfie')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('employees');
    }
};
