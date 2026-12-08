<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ উল্টো দিকে খবর (ওয়েবহুক) — নমুনা v6-এর পর্দা ২৭ "খবর HOOK ওয়েবহুক ও সই" (মালিক, ৭ ডিসেম্বর ২০২৬):
 *   "যে সফটওয়্যার আমাদের থেকে খবর চায় … তাদের ঠিকানা। প্রতিটা খবরে আমাদের সই, যাতে নকল ধরা যায়।"
 *
 * - `si_api_keys.webhook_url`     তাদের ঠিকানা — কেবল https, আর সাধারণ ইন্টারনেটের (ভেতরের/নিজের নেটওয়ার্ক নয়)
 * - `si_api_keys.webhook_secret`  সইয়ের গোপন চাবি — encrypted; বানানোর মুহূর্তে একবার দেখায়
 * - `si_webhook_sends`            প্রতিটা খবর — কী, কবে, কতবার চেষ্টা, শেষ উত্তর; ব্যর্থ হলে আবার চেষ্টার খাতা
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->string('webhook_url', 255)->nullable()->after('remote_url');
            $table->text('webhook_secret')->nullable()->after('webhook_url');
        });

        Schema::create('si_webhook_sends', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained('si_api_keys')->cascadeOnDelete();
            // entry.landed · entry.waiting · entry.dropped · entry.decided
            $table->string('event', 24);
            $table->json('payload');
            // pending · sent · failed
            $table->string('status', 8)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'api_key_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_webhook_sends');
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropColumn(['webhook_url', 'webhook_secret']);
        });
    }
};
