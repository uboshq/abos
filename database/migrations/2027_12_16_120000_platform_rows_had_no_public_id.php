<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ প্ল্যাটফর্মের টেবিলগুলোয় বাইরের কী (public_id) ছিল না — [[PublicIdTest]]; পুরনো সারিতেও একটা করে বসে।
 */
return new class extends Migration
{
    private const TABLES = [
        'company_api_keys', 'company_domains', 'company_webhook_sends', 'company_webhooks',
        'platform_announcements', 'platform_bill_notices', 'platform_company_features', 'platform_contracts',
        'platform_coupons', 'platform_document_acceptances', 'platform_documents', 'platform_features',
        'platform_pending_actions', 'platform_settings', 'platform_ticket_messages', 'platform_tickets', 'platform_view_grants',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name) || Schema::hasColumn($name, 'public_id')) {
                continue;
            }
            Schema::table($name, fn (Blueprint $table) => $table->publicId());
            DB::table($name)->whereNull('public_id')->orderBy('id')->select('id')
                ->chunkById(500, function ($rows) use ($name): void {
                    foreach ($rows as $row) {
                        DB::table($name)->where('id', $row->id)->update(['public_id' => (string) Str::uuid7()]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'public_id')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropUnique(['public_id']);
                    $table->dropColumn('public_id');
                });
            }
        }
    }
};
