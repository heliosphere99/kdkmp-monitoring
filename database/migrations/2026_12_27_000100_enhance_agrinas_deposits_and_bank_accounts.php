<?php

use App\Models\AgrinasBankAccount;
use App\Models\WaTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agrinas_bank_accounts')) {
            Schema::create('agrinas_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('nama_bank', 100);
                $table->string('nomor_rekening', 50);
                $table->string('atas_nama', 160);
                $table->string('catatan', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_default')->default(false)->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('agrinas_transfers')) {
            Schema::table('agrinas_transfers', function (Blueprint $table) {
                if (! Schema::hasColumn('agrinas_transfers', 'nomor_setoran')) {
                    $table->string('nomor_setoran', 60)->nullable()->unique()->after('id');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'agrinas_bank_account_id')) {
                    $table->foreignId('agrinas_bank_account_id')
                        ->nullable()
                        ->after('nominal')
                        ->constrained('agrinas_bank_accounts')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('agrinas_transfers', 'nama_bank_snapshot')) {
                    $table->string('nama_bank_snapshot', 100)->nullable()->after('bank_tujuan');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'nomor_rekening_snapshot')) {
                    $table->string('nomor_rekening_snapshot', 50)->nullable()->after('nomor_rekening');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'atas_nama_snapshot')) {
                    $table->string('atas_nama_snapshot', 160)->nullable()->after('nomor_rekening_snapshot');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'struk_close_shift_doc')) {
                    $table->json('struk_close_shift_doc')->nullable()->after('photos');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'bukti_transfer_doc')) {
                    $table->json('bukti_transfer_doc')->nullable()->after('struk_close_shift_doc');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'extra_attachments')) {
                    $table->json('extra_attachments')->nullable()->after('bukti_transfer_doc');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_verification_status')) {
                    $table->string('ai_verification_status', 20)->nullable()->index()->after('extra_attachments');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_db_amount')) {
                    $table->decimal('ai_db_amount', 15, 2)->nullable()->after('ai_verification_status');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_close_shift_amount')) {
                    $table->decimal('ai_close_shift_amount', 15, 2)->nullable()->after('ai_db_amount');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_transfer_amount')) {
                    $table->decimal('ai_transfer_amount', 15, 2)->nullable()->after('ai_close_shift_amount');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_raw_result')) {
                    $table->json('ai_raw_result')->nullable()->after('ai_transfer_amount');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'ai_verified_at')) {
                    $table->timestamp('ai_verified_at')->nullable()->after('ai_raw_result');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'user_validated_at')) {
                    $table->timestamp('user_validated_at')->nullable()->after('ai_verified_at');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'user_validated_by')) {
                    $table->foreignId('user_validated_by')
                        ->nullable()
                        ->after('user_validated_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('agrinas_transfers', 'public_token')) {
                    $table->uuid('public_token')->nullable()->unique()->after('verified_by');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'public_token_expires_at')) {
                    $table->timestamp('public_token_expires_at')->nullable()->after('public_token');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'share_duration_days')) {
                    $table->integer('share_duration_days')->nullable()->after('public_token_expires_at');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'share_show_notes')) {
                    $table->boolean('share_show_notes')->default(true)->after('share_duration_days');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'share_logo_mode')) {
                    $table->string('share_logo_mode', 20)->default('both')->after('share_show_notes');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'share_views_count')) {
                    $table->unsignedInteger('share_views_count')->default(0)->after('share_logo_mode');
                }
                if (! Schema::hasColumn('agrinas_transfers', 'share_last_viewed_at')) {
                    $table->timestamp('share_last_viewed_at')->nullable()->after('share_views_count');
                }
            });
        }

        // Seed 1 rekening default dari setting lama (jika tersedia & tabel masih kosong)
        if (Schema::hasTable('agrinas_bank_accounts') && AgrinasBankAccount::count() === 0) {
            $legacyBank = 'BRI / Agrinas';
            $legacyRek = '';
            if (Schema::hasTable('app_settings')) {
                $legacyBankRow = DB::table('app_settings')->where('key', 'agrinas_bank_name')->value('value');
                $legacyRekRow = DB::table('app_settings')->where('key', 'agrinas_account_number')->value('value');
                if (is_string($legacyBankRow) && trim($legacyBankRow) !== '') {
                    $legacyBank = trim($legacyBankRow);
                }
                if (is_string($legacyRekRow) && trim($legacyRekRow) !== '') {
                    $legacyRek = trim($legacyRekRow);
                }
            }
            if ($legacyRek !== '') {
                AgrinasBankAccount::create([
                    'nama_bank' => $legacyBank,
                    'nomor_rekening' => $legacyRek,
                    'atas_nama' => 'PT. Agrinas Pangan Nusantara',
                    'catatan' => 'Dimigrasikan otomatis dari Pengaturan',
                    'is_active' => true,
                    'is_default' => true,
                ]);
            }
        }

        if (Schema::hasTable('wa_templates')) {
            WaTemplate::firstOrCreate(
                ['kode' => 'setoran-agrinas-link-publik'],
                [
                    'nama' => 'Bagikan Link Publik Bukti Setoran Agrinas',
                    'kategori' => 'setoran_agrinas',
                    'isi_template' => "*BUKTI SETORAN PENJUALAN AGRINAS*\n{NAMA_KDKMP}\n\nNo. Setoran: *{NOMOR_SETORAN}*\nTanggal Setoran: {TANGGAL_SETORAN}\nAcuan Shift / Hari: {SHIFT_INFO}\nRekening Tujuan: {BANK_TUJUAN}\nNominal Penjualan: *{NOMINAL_PENJUALAN}*\nStatus Rekonsiliasi AI: {STATUS_REKONSILIASI_AI}\nLampiran Dokumen: {JUMLAH_LAMPIRAN}\n\nSilakan buka bukti lengkap (Struk Close Shift, SS Transfer & PDF A4) melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                    'is_active' => true,
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('agrinas_transfers')) {
            Schema::table('agrinas_transfers', function (Blueprint $table) {
                if (Schema::hasColumn('agrinas_transfers', 'agrinas_bank_account_id')) {
                    $table->dropConstrainedForeignId('agrinas_bank_account_id');
                }
                if (Schema::hasColumn('agrinas_transfers', 'user_validated_by')) {
                    $table->dropConstrainedForeignId('user_validated_by');
                }
                $cols = array_values(array_filter([
                    'nomor_setoran',
                    'nama_bank_snapshot',
                    'nomor_rekening_snapshot',
                    'atas_nama_snapshot',
                    'struk_close_shift_doc',
                    'bukti_transfer_doc',
                    'extra_attachments',
                    'ai_verification_status',
                    'ai_db_amount',
                    'ai_close_shift_amount',
                    'ai_transfer_amount',
                    'ai_raw_result',
                    'ai_verified_at',
                    'user_validated_at',
                    'public_token',
                    'public_token_expires_at',
                    'share_duration_days',
                    'share_show_notes',
                    'share_logo_mode',
                    'share_views_count',
                    'share_last_viewed_at',
                ], fn (string $c) => Schema::hasColumn('agrinas_transfers', $c)));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('agrinas_bank_accounts');
    }
};
