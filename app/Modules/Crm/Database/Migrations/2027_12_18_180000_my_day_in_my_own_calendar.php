<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "আমার দিন" নিজের ক্যালেন্ডারে (Google, Outlook, Apple) — iCal ফিডের লিংক (CRM ফাঁক-তালিকা, ক্যালেন্ডার সিঙ্ক ধাপ ১)।
 *
 *  - crm_calendar_feeds: কোম্পানিতে মানুষ প্রতি একটা লিংক; চাবি কেবল sha256-এ (লিংক একবারই দেখানো হয়)।
 *    নতুন লিংক বানালে আগেরটা বন্ধ; বন্ধ করলে ক্যালেন্ডার আর কিছু পায় না।
 * ⓘ একমুখী: ABOS → ক্যালেন্ডার। ক্যালেন্ডারের ব্যস্ত সময় ABOS-এ আনা (দুইমুখী) পরের ধাপ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_calendar_feeds')) {
            Schema::create('crm_calendar_feeds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcf_co_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmcf_user_fk')->cascadeOnDelete();
                $table->string('token_hash', 64)->unique('crmcf_tok_uq');
                $table->timestamp('last_read_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'user_id'], 'crmcf_user_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_calendar_feeds');
    }
};
