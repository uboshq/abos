<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখা (HubSpot/SF Pardot tracking), কেবল দর্শকের সম্মতিতে, উইজেটের শাখা ধরে।
 *
 * ⛔ সম্মতি না দিলে স্ক্রিপ্ট কিছুই পাঠায় না, আর সার্ভারও সম্মতি ছাড়া কিছু রাখে না। দর্শকের চাবি কেবল sha256-এ।
 *   পাতার কেবল path (query নয় — সেখানে ইমেইল-ফোন থাকতে পারে)। দর্শক "ভুলে যাও" বললে সব মোছা; ১৮০ দিনের পুরনো দেখা রাতে মোছা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_chat_widgets', 'track_on')) {
            Schema::table('crm_chat_widgets', function (Blueprint $table): void {
                $table->boolean('track_on')->default(false)->after('bot_asks_phone');
                $table->string('track_consent_text', 300)->nullable()->after('track_on');
            });
        }

        if (! Schema::hasTable('crm_site_visitors')) {
            Schema::create('crm_site_visitors', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmsvis_br_fk')->restrictOnDelete();
                $table->foreignId('widget_id')->constrained('crm_chat_widgets', 'id', 'crmsvis_wg_fk')->cascadeOnDelete();
                $table->char('key_hash', 64);
                $table->timestamp('consented_at');
                $table->string('consent_text', 300);
                $table->foreignId('conversation_id')->nullable()->constrained('crm_conversations', 'id', 'crmsvis_cv_fk')->nullOnDelete();
                $table->timestamp('first_seen_at');
                $table->timestamp('last_seen_at');
                $table->unsignedInteger('views')->default(0);
                $table->timestamps();

                $table->unique(['widget_id', 'key_hash'], 'crmsvis_key_uq');
                $table->index(['company_id', 'last_seen_at'], 'crmsvis_seen_ix');
            });
        }

        if (! Schema::hasTable('crm_site_views')) {
            Schema::create('crm_site_views', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmsvw_br_fk')->restrictOnDelete();
                $table->foreignId('visitor_id')->constrained('crm_site_visitors', 'id', 'crmsvw_vis_fk')->cascadeOnDelete();
                $table->string('path', 500);
                $table->string('title', 200)->nullable();
                $table->string('referrer', 300)->nullable();
                $table->timestamp('at');
                $table->timestamps();

                $table->index(['visitor_id', 'at'], 'crmsvw_vis_at_ix');
                $table->index(['company_id', 'at'], 'crmsvw_co_at_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_site_views');
        Schema::dropIfExists('crm_site_visitors');
        Schema::table('crm_chat_widgets', function (Blueprint $table): void {
            $table->dropColumn(['track_on', 'track_consent_text']);
        });
    }
};
