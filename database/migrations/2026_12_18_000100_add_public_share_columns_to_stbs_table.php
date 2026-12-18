<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stbs')) {
            return;
        }

        Schema::table('stbs', function (Blueprint $table) {
            if (! Schema::hasColumn('stbs', 'share_token')) {
                $table->string('share_token', 64)->nullable()->unique()->after('qc_status');
            }
            if (! Schema::hasColumn('stbs', 'share_expires_at')) {
                $table->timestamp('share_expires_at')->nullable()->after('share_token');
            }
            if (! Schema::hasColumn('stbs', 'share_duration_days')) {
                $table->integer('share_duration_days')->nullable()->after('share_expires_at');
            }
            if (! Schema::hasColumn('stbs', 'share_show_notes')) {
                $table->boolean('share_show_notes')->default(false)->after('share_duration_days');
            }
            if (! Schema::hasColumn('stbs', 'share_logo_mode')) {
                $table->string('share_logo_mode', 20)->default('both')->after('share_show_notes');
            }
            if (! Schema::hasColumn('stbs', 'share_views_count')) {
                $table->unsignedInteger('share_views_count')->default(0)->after('share_logo_mode');
            }
            if (! Schema::hasColumn('stbs', 'share_last_viewed_at')) {
                $table->timestamp('share_last_viewed_at')->nullable()->after('share_views_count');
            }

            if (! Schema::hasColumn('stbs', 'qc_share_token')) {
                $table->string('qc_share_token', 64)->nullable()->unique()->after('share_last_viewed_at');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_expires_at')) {
                $table->timestamp('qc_share_expires_at')->nullable()->after('qc_share_token');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_duration_days')) {
                $table->integer('qc_share_duration_days')->nullable()->after('qc_share_expires_at');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_show_notes')) {
                $table->boolean('qc_share_show_notes')->default(false)->after('qc_share_duration_days');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_logo_mode')) {
                $table->string('qc_share_logo_mode', 20)->default('both')->after('qc_share_show_notes');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_views_count')) {
                $table->unsignedInteger('qc_share_views_count')->default(0)->after('qc_share_logo_mode');
            }
            if (! Schema::hasColumn('stbs', 'qc_share_last_viewed_at')) {
                $table->timestamp('qc_share_last_viewed_at')->nullable()->after('qc_share_views_count');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('stbs')) {
            return;
        }

        $columns = [
            'share_token',
            'share_expires_at',
            'share_duration_days',
            'share_show_notes',
            'share_logo_mode',
            'share_views_count',
            'share_last_viewed_at',
            'qc_share_token',
            'qc_share_expires_at',
            'qc_share_duration_days',
            'qc_share_show_notes',
            'qc_share_logo_mode',
            'qc_share_views_count',
            'qc_share_last_viewed_at',
        ];

        $existing = array_values(array_filter($columns, fn (string $col) => Schema::hasColumn('stbs', $col)));
        if ($existing !== []) {
            Schema::table('stbs', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }
};
