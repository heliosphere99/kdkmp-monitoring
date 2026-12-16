<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $defaults = [
            ['key' => 'gemini_api_key', 'value' => '', 'type' => 'encrypted', 'group' => 'ai'],
            ['key' => 'gemini_model', 'value' => 'gemini-2.5-flash', 'type' => 'text', 'group' => 'ai'],
            ['key' => 'ai_enabled', 'value' => '0', 'type' => 'boolean', 'group' => 'ai'],
            ['key' => 'ai_quota_exhausted_until', 'value' => '', 'type' => 'text', 'group' => 'ai'],
            ['key' => 'ai_daily_request_count', 'value' => '0', 'type' => 'text', 'group' => 'ai'],
            ['key' => 'ai_daily_request_date', 'value' => '', 'type' => 'text', 'group' => 'ai'],
            ['key' => 'ai_daily_request_limit', 'value' => '1000', 'type' => 'text', 'group' => 'ai'],
            ['key' => 'gemini_models_cache', 'value' => '[]', 'type' => 'json', 'group' => 'ai'],
        ];

        foreach ($defaults as $row) {
            AppSetting::query()->firstOrCreate(
                ['key' => $row['key']],
                [
                    'value' => $row['value'],
                    'type' => $row['type'],
                    'group' => $row['group'],
                ]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        AppSetting::query()
            ->where('group', 'ai')
            ->whereIn('key', [
                'gemini_api_key',
                'gemini_model',
                'ai_enabled',
                'ai_quota_exhausted_until',
                'ai_daily_request_count',
                'ai_daily_request_date',
                'ai_daily_request_limit',
                'gemini_models_cache',
            ])
            ->delete();
    }
};
