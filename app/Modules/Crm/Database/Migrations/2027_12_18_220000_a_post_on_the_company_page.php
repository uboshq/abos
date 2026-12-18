<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * কোম্পানির ফেসবুক পেজে পোস্ট (CRM ফাঁক-তালিকা; HubSpot social publishing-এর মতো) — সময় ধরে, সই চালু থাকলে সইয়ের পরে।
 *
 *  - crm_social_posts: লেখা, লিংক, কখন; অবস্থা draft → waiting → approved → publishing → published / failed, বা cancelled।
 *    পেজের পোস্ট-আইডি আর Meta-র ভুলের লেখা (টোকেন কখনো নয়)।
 *  - পেজের আইডি আর টোকেন: notification_channels-এর সারিতে, এনক্রিপ্ট করা ([[SocialPosts::CHANNEL]]) — নতুন টেবিল নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_social_posts')) {
            Schema::create('crm_social_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsp_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmsp_br_fk')->restrictOnDelete();
                $table->string('network', 16)->default('facebook');
                $table->text('message');
                $table->string('link', 500)->nullable();
                $table->dateTime('publish_at')->nullable();
                $table->string('status', 16)->default('draft');
                $table->string('external_id', 120)->nullable();
                $table->string('error', 500)->nullable();
                $table->unsignedTinyInteger('tries')->default(0);
                $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'crmsp_ap_fk')->nullOnDelete();
                $table->dateTime('approved_at')->nullable();
                $table->dateTime('published_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmsp_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['company_id', 'status', 'publish_at'], 'crmsp_due_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_social_posts');
    }
};
