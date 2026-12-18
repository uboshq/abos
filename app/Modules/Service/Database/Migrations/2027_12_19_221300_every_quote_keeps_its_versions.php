<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৩ (১৯ ডিসেম্বর ২০২৬) — প্রস্তাবের সংস্করণ: প্রতিবার প্রস্তাব রাখলে আগেরটা মোছে না, ছবি থেকে যায়
 * (ServiceTitan/Shopmonkey estimate revisions) — কোন সংস্করণে গ্রাহক "হ্যাঁ"/"না" বলেছিলেন, তাও।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_quote_versions — [[QuoteVersion]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_quote_versions')) {
            return;
        }
        Schema::create('svc_quote_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('job_card_id')->index();
            $table->unsignedInteger('version');
            $table->text('diagnosis')->nullable();
            $table->decimal('fee', 18, 4)->default(0);
            $table->decimal('total', 18, 4)->default(0);
            $table->json('lines');
            $table->string('consent_state', 20)->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->unsignedBigInteger('made_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_quote_versions');
    }
};
