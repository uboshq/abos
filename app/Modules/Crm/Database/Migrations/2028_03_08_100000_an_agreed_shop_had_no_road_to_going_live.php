<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দোকান যাচাই → প্রস্তাব → চালু করার সারি (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
 * ⓘ যাচাইয়ে একবারের সেটআপ খরচ; আর রাজি হওয়া প্রতিটা দোকান এক সারিতে, পাঁচ ধাপে — রাজি · টাকা পেয়েছি · কোম্পানি খোলা ·
 *   পণ্য আর পুরনো হিসাব তোলা · প্রশিক্ষণ দিয়ে চালু। প্রতিটা ধাপ কবে হলো তার তারিখ, তাই কোন ধাপে কতদিন আটকে তা গোনা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_shop_visits') && ! Schema::hasColumn('crm_shop_visits', 'setup_fee')) {
            Schema::table('crm_shop_visits', function (Blueprint $table): void {
                $table->decimal('setup_fee', 16, 4)->nullable();
            });
        }

        if (! Schema::hasTable('crm_onboardings')) {
            Schema::create('crm_onboardings', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmob_co_fk')->cascadeOnDelete();
                $table->foreignId('shop_visit_id')->constrained('crm_shop_visits', 'id', 'crmob_visit_fk')->restrictOnDelete();
                $table->string('shop_name', 150);
                $table->unsignedTinyInteger('step')->default(1);
                $table->dateTime('agreed_at');
                $table->dateTime('paid_at')->nullable();
                $table->dateTime('opened_at')->nullable();
                $table->dateTime('data_at')->nullable();
                $table->dateTime('live_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmob_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'shop_visit_id'], 'crmob_visit_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_onboardings');

        if (Schema::hasTable('crm_shop_visits') && Schema::hasColumn('crm_shop_visits', 'setup_fee')) {
            Schema::table('crm_shop_visits', function (Blueprint $table): void {
                $table->dropColumn('setup_fee');
            });
        }
    }
};
