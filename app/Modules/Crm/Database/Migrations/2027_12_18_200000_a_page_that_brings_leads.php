<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ল্যান্ডিং পেজ (CRM ফাঁক-তালিকা; HubSpot/Mailchimp landing page-এর মতো) — প্রচারণার নিজের পাতা, ভেতরে ওয়েব-ফর্ম।
 *
 *  - crm_landing_pages: শিরোনাম, লেখা, কয়েকটা মূল কথা, বোতামের লেখা; কোন ওয়েব-ফর্মে জমা (লিড, স্প্যাম, সীমা সব [[WebForms]]-এ)।
 *    ঠিকানা = নামের slug + ছয় অক্ষর (অনুমান করা যায় না, সব কোম্পানিতে অনন্য)। কতবার দেখা হল গোনা।
 *  - crm_web_form_entries.landing_page_id + utm: কোন পাতা থেকে, কোন বিজ্ঞাপন/লিংক থেকে (utm_source/medium/campaign)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_landing_pages')) {
            Schema::create('crm_landing_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmlp_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmlp_br_fk')->restrictOnDelete();
                $table->foreignId('web_form_id')->constrained('crm_web_forms', 'id', 'crmlp_wf_fk')->restrictOnDelete();
                $table->string('slug', 90)->unique('crmlp_slug_uq');
                $table->string('title', 150);
                $table->string('intro', 3000)->nullable();
                $table->json('points')->nullable();
                $table->string('button_label', 60)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('views')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmlp_by_fk')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('crm_web_form_entries', 'landing_page_id')) {
            Schema::table('crm_web_form_entries', function (Blueprint $table) {
                $table->foreignId('landing_page_id')->nullable()->after('form_id')
                    ->constrained('crm_landing_pages', 'id', 'crmwe_lp_fk')->nullOnDelete();
                $table->json('utm')->nullable()->after('payload');
            });
        }
    }

    public function down(): void
    {
        Schema::table('crm_web_form_entries', function (Blueprint $table) {
            $table->dropForeign('crmwe_lp_fk');
            $table->dropColumn(['landing_page_id', 'utm']);
        });
        Schema::dropIfExists('crm_landing_pages');
    }
};
