<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * মেইল-প্রচারণার খোলা আর ক্লিক মাপা (CRM ফাঁক-তালিকা; HubSpot/Mailchimp-এর open/click tracking-এর মতো)।
 *
 *  - crm_campaigns.track: এই প্রচারণায় মাপা হবে কি না (ডিফল্ট হ্যাঁ; বন্ধ করলে মেইলে কোনো ছবি বা ঘুরপথের লিংক যায় না)।
 *  - crm_campaign_sends: প্রতি মেইলের নিজের ৪০ অক্ষরের চাবি, প্রথম খোলা/ক্লিকের সময় আর কতবার।
 *  - crm_campaign_clicks: কোন লিংকে কখন — শুধু যোগ হয়; IP বা ব্রাউজার রাখা হয় না।
 * ⓘ খোলা মাপা আন্দাজ মাত্র (অনেক মেইল ছবি আটকায়, কেউ কেউ আগেই খুলে রাখে) — পর্দায় তাই "আনুমানিক"।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_campaigns', 'track')) {
            Schema::table('crm_campaigns', function (Blueprint $table) {
                $table->boolean('track')->default(true)->after('ab_winner');
            });
        }

        if (! Schema::hasColumn('crm_campaign_sends', 'track_token')) {
            Schema::table('crm_campaign_sends', function (Blueprint $table) {
                $table->string('track_token', 40)->nullable()->unique('crmcs2_trk_uq')->after('sms_outbox_id');
                $table->timestamp('opened_at')->nullable()->after('track_token');
                $table->unsignedInteger('open_count')->default(0)->after('opened_at');
                $table->timestamp('clicked_at')->nullable()->after('open_count');
                $table->unsignedInteger('click_count')->default(0)->after('clicked_at');
            });
        }

        if (! Schema::hasTable('crm_campaign_clicks')) {
            Schema::create('crm_campaign_clicks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcc_co_fk')->cascadeOnDelete();
                $table->foreignId('campaign_id')->constrained('crm_campaigns', 'id', 'crmcc_cp_fk')->cascadeOnDelete();
                $table->foreignId('send_id')->constrained('crm_campaign_sends', 'id', 'crmcc_snd_fk')->cascadeOnDelete();
                $table->unsignedSmallInteger('link_no');
                $table->string('url', 2000);
                $table->timestamp('at');

                $table->index(['campaign_id', 'link_no'], 'crmcc_link_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_campaign_clicks');

        Schema::table('crm_campaign_sends', function (Blueprint $table) {
            $table->dropUnique('crmcs2_trk_uq');
            $table->dropColumn(['track_token', 'opened_at', 'open_count', 'clicked_at', 'click_count']);
        });

        Schema::table('crm_campaigns', function (Blueprint $table) {
            $table->dropColumn('track');
        });
    }
};
