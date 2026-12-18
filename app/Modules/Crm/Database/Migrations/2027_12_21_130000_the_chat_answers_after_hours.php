<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৪ — চ্যাট-উইজেটের নিয়মের বট (HubSpot chatflows): অফিস-সময়ের বাইরে উত্তর, জ্ঞানভাণ্ডারের লেখা, ফোন নম্বর চাওয়া,
 * "মানুষ চাই" বললে হাতবদল ([[ChatBot]])। ⓘ বট ডিফল্টে বন্ধ — প্রশাসক চালু করেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_chat_widgets', 'bot_on')) {
            Schema::table('crm_chat_widgets', function (Blueprint $table): void {
                $table->boolean('bot_on')->default(false);
                $table->time('open_from')->nullable();
                $table->time('open_to')->nullable();
                $table->json('open_days')->nullable();
                $table->string('away_text', 500)->nullable();
                $table->boolean('bot_kb')->default(true);
                $table->boolean('bot_asks_phone')->default(true);
            });
        }
    }

    public function down(): void
    {
        Schema::table('crm_chat_widgets', function (Blueprint $table): void {
            $table->dropColumn(['bot_on', 'open_from', 'open_to', 'open_days', 'away_text', 'bot_kb', 'bot_asks_phone']);
        });
    }
};
