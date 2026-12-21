<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দোকান যাচাই — মাঠে দোকানে গিয়ে প্রয়োজন যাচাইয়ের ফর্ম, CRM-এ (মালিক, ২১ ডিসেম্বর ২০২৬, Nexus CO মারফত:
 *   "অ্যাবসের CRMও সেম জিনিসটা আপডেট করে ফেলতে"; কাগজের ফর্ম Managio মাঠের ফর্ম/managio-dokan-jachai-form)।
 *
 * ⓘ একটা যাচাই = একটা সাক্ষাৎ: কোন লিডের (দোকান), কে করলেন, কোথায় (GPS), কী জানা গেল (প্রশ্নের উত্তর — প্রশ্ন কোম্পানির
 *   নিজের প্লেবুক থেকে, কোডে নয়), কী প্রস্তাব, কতটা আগ্রহ, পরের সাক্ষাৎ (একটা কাজ হয়ে CRM-এ বসে), আর দোকানদারের সম্মতি।
 * ⛔ প্রতিটা ধাপ নিজের পাহারায়; বিদেশি চাবির নাম `crmdj_` (অন্য টেবিলে নেই — MySQL-এ নাম গোটা ডেটাবেজে এক)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_shop_visits')) {
            Schema::create('crm_shop_visits', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdj_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmdj_br_fk')->restrictOnDelete();
                $table->string('document_no', 30);
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmdj_lead_fk')->nullOnDelete();
                $table->foreignId('playbook_id')->nullable()->constrained('crm_playbooks', 'id', 'crmdj_pb_fk')->nullOnDelete();
                $table->foreignId('surveyed_by')->constrained('users', 'id', 'crmdj_by_fk')->restrictOnDelete();
                $table->dateTime('visited_at');
                // ⓘ মাঠে ফোনে (field) না কাগজ থেকে তোলা (paper) — কাগজে তারিখ পেছনে যেতে পারে, GPS ঐচ্ছিক, ফর্মের ছবি লাগে
                $table->string('source', 8)->default('field');

                // ১ · দোকান ও মালিক
                $table->string('shop_name', 150);
                $table->string('owner_name', 120)->nullable();
                $table->string('phone', 30)->nullable(); // ⓘ সম্মতি না দিলে নম্বর রাখা হয় না
                $table->string('whatsapp', 30)->nullable();
                $table->string('address', 300)->nullable();
                $table->string('web_page', 200)->nullable();
                $table->string('spoke_with', 120)->nullable();
                $table->string('decides', 12)->nullable(); // same | owner | partner

                // কোথায় — ফোনের GPS
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->unsignedInteger('gps_accuracy_m')->nullable();
                // ⓘ ৫০ মিটারের ভিতরে আরেকটা যাচাই থাকলে — কেন এটা আলাদা দোকান
                $table->string('near_reason', 300)->nullable();

                // ২–৪ · প্রশ্নের উত্তর — প্রতিটায় প্রশ্নের লেখা আর অপশনের ছবি, তাই প্রশ্ন বদলালেও পুরনো যাচাই ঠিক পড়ে
                $table->json('answers')->nullable();
                $table->unsignedTinyInteger('score')->nullable();
                $table->string('own_words', 1000)->nullable();

                // ৫ · প্রস্তাব
                $table->json('package')->nullable();
                $table->unsignedSmallInteger('users_count')->nullable();
                $table->decimal('offered_price', 16, 4)->nullable();
                $table->string('proposal_note', 1000)->nullable();

                // ৬ · ফলাফল ও পরের ধাপ
                $table->string('interest', 8); // hot | warm | cold
                $table->boolean('leaflet_given')->default(false);
                $table->boolean('demo_shown')->default(false);
                $table->string('next_step', 12)->nullable(); // revisit | phone_demo | setup
                $table->dateTime('next_visit_at')->nullable();
                $table->string('best_call_time', 80)->nullable();
                $table->string('objections', 1000)->nullable();
                $table->foreignId('followup_activity_id')->nullable()->constrained('crm_activities', 'id', 'crmdj_act_fk')->nullOnDelete();

                // সম্মতি
                $table->boolean('consent')->default(false);

                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmdj_cr_fk')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['company_id', 'document_no'], 'crmdj_no_uq');
                $table->index(['company_id', 'visited_at'], 'crmdj_when_ix');
                $table->index(['company_id', 'phone'], 'crmdj_phone_ix');
                $table->index(['company_id', 'interest'], 'crmdj_interest_ix');
                $table->index(['company_id', 'surveyed_by', 'visited_at'], 'crmdj_who_ix');
            });
        }

        // ⓘ প্লেবুক কিসের — ডিলের ধাপের, না দোকান যাচাইয়ের; যাচাইয়ের প্রশ্ন ডিলের পাতায় যেন না ওঠে
        if (Schema::hasTable('crm_playbooks') && ! Schema::hasColumn('crm_playbooks', 'purpose')) {
            Schema::table('crm_playbooks', function (Blueprint $table) {
                $table->string('purpose', 20)->default('deal');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_playbooks') && Schema::hasColumn('crm_playbooks', 'purpose')) {
            Schema::table('crm_playbooks', function (Blueprint $table) {
                $table->dropColumn('purpose');
            });
        }
        Schema::dropIfExists('crm_shop_visits');
    }
};
