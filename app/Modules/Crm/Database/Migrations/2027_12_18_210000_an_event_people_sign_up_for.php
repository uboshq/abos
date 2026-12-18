<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ইভেন্ট আর ওয়েবিনার (CRM ফাঁক-তালিকা; HubSpot/Salesforce events-এর মতো) — নাম লেখানো, আসন, উপস্থিতি।
 *
 *  - crm_events: শিরোনাম, কখন, কোথায় বা অনলাইন লিংক, আসন; খোলা নিবন্ধন-পাতার ৪০ অক্ষরের চাবি।
 *  - crm_event_registrations: কে নাম লেখালেন (লিডসহ); registered → attended / no_show / cancelled।
 *    নিজের ছোট কোড (দরজায় মিলিয়ে উপস্থিতি), বাতিলের চাবি কেবল sha256। একই ইভেন্টে একই ফোন দুবার নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_events')) {
            Schema::create('crm_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmev_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmev_br_fk')->restrictOnDelete();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmev_own_fk')->restrictOnDelete();
                $table->string('title', 150);
                $table->string('about', 3000)->nullable();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->string('place', 200)->nullable();
                $table->string('online_link', 500)->nullable();
                $table->unsignedInteger('seats')->nullable();
                $table->string('token', 40)->unique('crmev_tok_uq');
                $table->boolean('is_open')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmev_by_fk')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_event_registrations')) {
            Schema::create('crm_event_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmer_co_fk')->cascadeOnDelete();
                $table->foreignId('event_id')->constrained('crm_events', 'id', 'crmer_ev_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->string('name', 150);
                $table->string('phone', 20)->nullable();
                $table->string('email', 190)->nullable();
                $table->string('code', 8);
                $table->string('status', 12)->default('registered');
                $table->string('cancel_token_hash', 64)->unique('crmer_cancel_uq');
                $table->dateTime('attended_at')->nullable();
                $table->timestamps();

                $table->unique(['event_id', 'phone'], 'crmer_phone_uq');
                $table->unique(['event_id', 'code'], 'crmer_code_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_event_registrations');
        Schema::dropIfExists('crm_events');
    }
};
